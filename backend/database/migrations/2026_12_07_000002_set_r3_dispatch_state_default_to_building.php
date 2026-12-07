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

        if (Schema::hasColumn('delivery_batches', 'dispatch_state')) {
            DB::statement(<<<'SQL'
                ALTER TABLE delivery_batches
                    MODIFY COLUMN batch_status ENUM('building','offered','accepted','in_progress','paused_emergency','completed','cancelled','expired') NOT NULL DEFAULT 'building',
                    MODIFY COLUMN dispatch_state ENUM('building','offered','urgent_pool','assigned','closed') NOT NULL DEFAULT 'building'
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $buildingCount = (int) DB::table('delivery_batches')
            ->where(function ($q): void {
                $q->where('batch_status', 'building')
                    ->orWhere('dispatch_state', 'building');
            })
            ->count();

        if ($buildingCount > 0) {
            throw new RuntimeException(
                "Cannot rollback R3 Batch 2 default migration while {$buildingCount} building batch row(s) exist."
            );
        }

        if (Schema::hasColumn('delivery_batches', 'dispatch_state')) {
            DB::statement(<<<'SQL'
                ALTER TABLE delivery_batches
                    MODIFY COLUMN batch_status ENUM('offered','accepted','in_progress','paused_emergency','completed','cancelled','expired') NOT NULL DEFAULT 'offered',
                    MODIFY COLUMN dispatch_state ENUM('building','offered','urgent_pool','assigned','closed') NOT NULL DEFAULT 'offered'
            SQL);
        }
    }
};
