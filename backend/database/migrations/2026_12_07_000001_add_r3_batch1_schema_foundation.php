<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $this->runPreflightChecks();

        if (! Schema::hasColumn('delivery_batches', 'dispatch_state')) {
            DB::statement(<<<'SQL'
                ALTER TABLE delivery_batches
                    ADD COLUMN dispatch_state ENUM('building','offered','urgent_pool','assigned','closed') NOT NULL DEFAULT 'offered' AFTER batch_status,
                    ADD COLUMN dispatch_round SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER dispatch_state
            SQL);

            DB::statement(<<<'SQL'
                UPDATE delivery_batches
                SET dispatch_state = CASE
                        WHEN batch_status IN ('accepted', 'in_progress', 'paused_emergency') THEN 'assigned'
                        ELSE 'closed'
                    END,
                    dispatch_round = 1
            SQL);
        }

        if (! Schema::hasColumn('delivery_batches', 'active_rider_key')) {
            DB::statement(<<<'SQL'
                ALTER TABLE delivery_batches
                    ADD COLUMN active_rider_key BIGINT UNSIGNED GENERATED ALWAYS AS (
                        IF(
                            rider_id IS NOT NULL
                            AND dispatch_state IN ('offered', 'assigned')
                            AND batch_status IN ('offered', 'accepted', 'in_progress', 'paused_emergency'),
                            rider_id,
                            NULL
                        )
                    ) STORED AFTER rider_id,
                    ADD UNIQUE KEY uk_delivery_batches_active_rider (active_rider_key),
                    ADD KEY idx_delivery_batches_dispatch_state (dispatch_state, zone_city_id)
            SQL);
        }

        DB::statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS batch_offer_attempts (
                attempt_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                batch_id       BIGINT UNSIGNED NOT NULL,
                dispatch_round SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                rider_id       BIGINT UNSIGNED NOT NULL,
                attempt_status ENUM('offered','accepted','declined','expired','cancelled','urgent_claimed') NOT NULL DEFAULT 'offered',
                offered_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expires_at     DATETIME NULL DEFAULT NULL,
                responded_at   TIMESTAMP NULL DEFAULT NULL,
                created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (attempt_id),
                UNIQUE KEY uk_batch_round_rider (batch_id, dispatch_round, rider_id),
                KEY idx_batch_offer_attempts_batch_status (batch_id, attempt_status),
                KEY idx_batch_offer_attempts_rider_status (rider_id, attempt_status),
                CONSTRAINT fk_batch_offer_attempts_batch FOREIGN KEY (batch_id) REFERENCES delivery_batches (batch_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                CONSTRAINT fk_batch_offer_attempts_rider FOREIGN KEY (rider_id) REFERENCES riders (rider_id) ON DELETE RESTRICT ON UPDATE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('DROP TABLE IF EXISTS batch_offer_attempts');

        if (Schema::hasColumn('delivery_batches', 'active_rider_key')) {
            DB::statement(<<<'SQL'
                ALTER TABLE delivery_batches
                    DROP INDEX uk_delivery_batches_active_rider,
                    DROP INDEX idx_delivery_batches_dispatch_state,
                    DROP COLUMN active_rider_key
            SQL);
        }

        if (Schema::hasColumn('delivery_batches', 'dispatch_state')) {
            DB::statement(<<<'SQL'
                ALTER TABLE delivery_batches
                    DROP COLUMN dispatch_round,
                    DROP COLUMN dispatch_state
            SQL);
        }
    }

    private function runPreflightChecks(): void
    {
        $offeredBatches = DB::table('delivery_batches')
            ->where('batch_status', 'offered')
            ->orderBy('batch_id')
            ->pluck('batch_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($offeredBatches !== []) {
            throw new RuntimeException(
                'Cannot apply R3 Batch 1 migration: unexpected pre-existing offered delivery_batches found (batch_id: '
                .implode(', ', $offeredBatches).').'
            );
        }

        $duplicateBatchRiders = DB::table('delivery_batches')
            ->selectRaw('rider_id, GROUP_CONCAT(batch_id ORDER BY batch_id) AS batch_ids')
            ->whereNotNull('rider_id')
            ->whereIn('batch_status', ['offered', 'accepted', 'in_progress', 'paused_emergency'])
            ->groupBy('rider_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicateBatchRiders->isNotEmpty()) {
            $details = $duplicateBatchRiders
                ->map(static fn ($row): string => "rider_id={$row->rider_id} (batch_ids: {$row->batch_ids})")
                ->implode('; ');
            throw new RuntimeException(
                "Cannot apply R3 Batch 1 migration: duplicate active delivery_batches per rider: {$details}."
            );
        }

        $duplicateLegacyRiders = DB::table('deliveries')
            ->selectRaw('rider_id, GROUP_CONCAT(delivery_id ORDER BY delivery_id) AS delivery_ids')
            ->whereNull('batch_id')
            ->whereNotNull('rider_id')
            ->whereIn('delivery_status', ['accepted', 'picked_up', 'in_transit'])
            ->groupBy('rider_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicateLegacyRiders->isNotEmpty()) {
            $details = $duplicateLegacyRiders
                ->map(static fn ($row): string => "rider_id={$row->rider_id} (delivery_ids: {$row->delivery_ids})")
                ->implode('; ');
            throw new RuntimeException(
                "Cannot apply R3 Batch 1 migration: multiple active legacy unbatched deliveries per rider: {$details}."
            );
        }

        $crossConflicts = DB::table('delivery_batches as b')
            ->join('deliveries as d', 'd.rider_id', '=', 'b.rider_id')
            ->whereNotNull('b.rider_id')
            ->whereIn('b.batch_status', ['offered', 'accepted', 'in_progress', 'paused_emergency'])
            ->whereNull('d.batch_id')
            ->whereIn('d.delivery_status', ['accepted', 'picked_up', 'in_transit'])
            ->select(['b.rider_id', 'b.batch_id', 'd.delivery_id'])
            ->get();

        if ($crossConflicts->isNotEmpty()) {
            $details = $crossConflicts
                ->map(static fn ($row): string => "rider_id={$row->rider_id} (batch_id={$row->batch_id}, legacy_delivery_id={$row->delivery_id})")
                ->implode('; ');
            throw new RuntimeException(
                "Cannot apply R3 Batch 1 migration: rider has both active batch and legacy unbatched delivery: {$details}."
            );
        }
    }
};
