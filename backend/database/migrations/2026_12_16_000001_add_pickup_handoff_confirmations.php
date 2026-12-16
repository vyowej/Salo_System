<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('deliveries', function (Blueprint $table): void {
            if (! Schema::hasColumn('deliveries', 'rider_pickup_confirmed_at')) {
                $table->timestamp('rider_pickup_confirmed_at')->nullable()->after('pickup_arrived_at');
            }
            if (! Schema::hasColumn('deliveries', 'restaurant_handoff_confirmed_at')) {
                $table->timestamp('restaurant_handoff_confirmed_at')->nullable()->after('rider_pickup_confirmed_at');
            }
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('deliveries', function (Blueprint $table): void {
            $columns = [];
            if (Schema::hasColumn('deliveries', 'rider_pickup_confirmed_at')) {
                $columns[] = 'rider_pickup_confirmed_at';
            }
            if (Schema::hasColumn('deliveries', 'restaurant_handoff_confirmed_at')) {
                $columns[] = 'restaurant_handoff_confirmed_at';
            }
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
