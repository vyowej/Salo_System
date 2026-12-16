<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            "ALTER TABLE restaurants MODIFY inventory_deduction_mode ENUM('manual', 'on_completion', 'on_checkout') NOT NULL DEFAULT 'manual'"
        );
    }

    public function down(): void
    {
        DB::table('restaurants')
            ->where('inventory_deduction_mode', 'on_checkout')
            ->update(['inventory_deduction_mode' => 'manual']);

        DB::statement(
            "ALTER TABLE restaurants MODIFY inventory_deduction_mode ENUM('manual', 'on_completion') NOT NULL DEFAULT 'manual'"
        );
    }
};
