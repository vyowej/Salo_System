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

        $duplicateActive = DB::table('deliveries')
            ->select('order_id')
            ->whereNotIn('delivery_status', ['cancelled', 'failed'])
            ->groupBy('order_id')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateActive) {
            throw new RuntimeException(
                "Cannot apply R2-A migration: duplicate active deliveries exist for order_id {$duplicateActive->order_id}."
            );
        }

        DB::statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS delivery_batches (
                batch_id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                rider_id         BIGINT UNSIGNED NULL COMMENT 'Offered or assigned rider; NULL only if unassigned',
                zone_city_id     BIGINT UNSIGNED NOT NULL COMMENT 'Dispatch city scope from cities',
                batch_status     ENUM('offered','accepted','in_progress','paused_emergency','completed','cancelled','expired') NOT NULL DEFAULT 'offered',
                route_version    SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                current_stop_seq TINYINT UNSIGNED NOT NULL DEFAULT 1,
                offer_expires_at DATETIME NULL COMMENT 'Lazy-expiry deadline while batch_status = offered',
                accepted_at      TIMESTAMP NULL DEFAULT NULL,
                completed_at     TIMESTAMP NULL DEFAULT NULL,
                cancelled_at     TIMESTAMP NULL DEFAULT NULL,
                created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (batch_id),
                KEY idx_delivery_batches_rider_status (rider_id, batch_status),
                KEY idx_delivery_batches_status_expires (batch_status, offer_expires_at),
                KEY idx_delivery_batches_zone (zone_city_id, batch_status),
                CONSTRAINT fk_delivery_batches_rider FOREIGN KEY (rider_id) REFERENCES riders (rider_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                CONSTRAINT fk_delivery_batches_city FOREIGN KEY (zone_city_id) REFERENCES cities (city_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                CONSTRAINT chk_delivery_batches_stop_seq CHECK (current_stop_seq >= 1)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);

        if (! Schema::hasColumn('deliveries', 'batch_id')) {
            DB::statement(<<<'SQL'
                ALTER TABLE deliveries
                    ADD COLUMN batch_id          BIGINT UNSIGNED NULL AFTER order_id,
                    ADD COLUMN pickup_seq        TINYINT UNSIGNED NULL AFTER delivery_status,
                    ADD COLUMN dropoff_seq       TINYINT UNSIGNED NULL AFTER pickup_seq,
                    ADD COLUMN pickup_arrived_at TIMESTAMP NULL DEFAULT NULL AFTER accepted_at,
                    ADD COLUMN active_order_key  BIGINT UNSIGNED GENERATED ALWAYS AS (
                        IF(delivery_status IN ('cancelled', 'failed'), NULL, order_id)
                    ) STORED COMMENT 'At most 1 non-terminal delivery per order; preserves failed/cancelled attempts',
                    ADD KEY idx_deliveries_order (order_id),
                    DROP INDEX uk_deliveries_order,
                    ADD UNIQUE KEY uk_deliveries_active_order (active_order_key),
                    ADD KEY idx_deliveries_batch_seq (batch_id, pickup_seq, dropoff_seq),
                    ADD CONSTRAINT fk_deliveries_batch FOREIGN KEY (batch_id) REFERENCES delivery_batches (batch_id) ON DELETE SET NULL ON UPDATE RESTRICT,
                    ADD CONSTRAINT chk_deliveries_stop_precedence CHECK (
                        pickup_seq IS NULL OR dropoff_seq IS NULL OR pickup_seq < dropoff_seq
                    )
            SQL);
        }

        if (! Schema::hasColumn('orders', 'ready_at')) {
            DB::statement(<<<'SQL'
                ALTER TABLE orders
                    ADD COLUMN ready_at TIMESTAMP NULL DEFAULT NULL AFTER accepted_at
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $duplicateHistory = DB::table('deliveries')
            ->select('order_id')
            ->groupBy('order_id')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateHistory) {
            throw new RuntimeException(
                "Cannot safely rollback R2-A migration: order_id {$duplicateHistory->order_id} has multiple delivery history rows (reassignment/failed attempts). Archive or resolve duplicate rows manually rather than deleting history."
            );
        }

        if (Schema::hasColumn('orders', 'ready_at')) {
            DB::statement('ALTER TABLE orders DROP COLUMN ready_at');
        }

        if (Schema::hasColumn('deliveries', 'batch_id')) {
            DB::statement(<<<'SQL'
                ALTER TABLE deliveries
                    DROP CONSTRAINT chk_deliveries_stop_precedence,
                    DROP FOREIGN KEY fk_deliveries_batch,
                    DROP INDEX uk_deliveries_active_order,
                    DROP INDEX idx_deliveries_batch_seq,
                    ADD UNIQUE KEY uk_deliveries_order (order_id),
                    DROP INDEX idx_deliveries_order,
                    DROP COLUMN active_order_key,
                    DROP COLUMN pickup_arrived_at,
                    DROP COLUMN dropoff_seq,
                    DROP COLUMN pickup_seq,
                    DROP COLUMN batch_id
            SQL);
        }

        DB::statement('DROP TABLE IF EXISTS delivery_batches');
    }
};
