<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table): void {
            if (! Schema::hasColumn('restaurants', 'reservation_duration_tiers')) {
                $table->json('reservation_duration_tiers')->nullable()->after('reservation_duration_minutes');
            }
            if (! Schema::hasColumn('restaurants', 'reservation_turnover_buffer_minutes')) {
                $table->unsignedSmallInteger('reservation_turnover_buffer_minutes')
                    ->default(15)
                    ->after('reservation_duration_tiers');
            }
        });

        Schema::table('reservations', function (Blueprint $table): void {
            if (! Schema::hasColumn('reservations', 'duration_minutes')) {
                $table->unsignedSmallInteger('duration_minutes')->nullable()->after('reservation_end');
            }
            if (! Schema::hasColumn('reservations', 'turnover_buffer_minutes')) {
                $table->unsignedSmallInteger('turnover_buffer_minutes')->default(0)->after('duration_minutes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            if (Schema::hasColumn('reservations', 'turnover_buffer_minutes')) {
                $table->dropColumn('turnover_buffer_minutes');
            }
            if (Schema::hasColumn('reservations', 'duration_minutes')) {
                $table->dropColumn('duration_minutes');
            }
        });

        Schema::table('restaurants', function (Blueprint $table): void {
            if (Schema::hasColumn('restaurants', 'reservation_turnover_buffer_minutes')) {
                $table->dropColumn('reservation_turnover_buffer_minutes');
            }
            if (Schema::hasColumn('restaurants', 'reservation_duration_tiers')) {
                $table->dropColumn('reservation_duration_tiers');
            }
        });
    }
};
