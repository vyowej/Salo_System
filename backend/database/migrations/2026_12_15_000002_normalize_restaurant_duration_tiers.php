<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('restaurant_reservation_duration_tiers')) {
            Schema::create('restaurant_reservation_duration_tiers', function (Blueprint $table): void {
                $table->id('tier_id');
                $table->unsignedBigInteger('restaurant_id');
                $table->unsignedSmallInteger('min_guests');
                $table->unsignedSmallInteger('max_guests')->nullable();
                $table->unsignedSmallInteger('duration_minutes');
                $table->unsignedTinyInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['restaurant_id', 'min_guests'], 'uk_rrdt_restaurant_min');
                $table->index(['restaurant_id', 'sort_order'], 'idx_rrdt_restaurant_sort');
                $table->foreign('restaurant_id', 'fk_rrdt_restaurant')
                    ->references('restaurant_id')
                    ->on('restaurants')
                    ->cascadeOnDelete();
            });

            DB::statement('ALTER TABLE `restaurant_reservation_duration_tiers` ADD CONSTRAINT `chk_rrdt_guests` CHECK (`min_guests` >= 1 AND (`max_guests` IS NULL OR `max_guests` >= `min_guests`))');
            DB::statement('ALTER TABLE `restaurant_reservation_duration_tiers` ADD CONSTRAINT `chk_rrdt_duration` CHECK (`duration_minutes` BETWEEN 30 AND 360)');
        }

        if (Schema::hasColumn('restaurants', 'reservation_duration_tiers')) {
            $restaurants = DB::table('restaurants')
                ->whereNotNull('reservation_duration_tiers')
                ->get(['restaurant_id', 'reservation_duration_tiers']);

            $now = now();
            foreach ($restaurants as $row) {
                $decoded = json_decode((string) $row->reservation_duration_tiers, true);
                if (! is_array($decoded) || $decoded === []) {
                    continue;
                }

                foreach (array_values($decoded) as $idx => $tier) {
                    if (! is_array($tier)) {
                        continue;
                    }
                    $min = max(1, (int) ($tier['min_guests'] ?? 1));
                    $max = isset($tier['max_guests']) && $tier['max_guests'] !== null ? max($min, (int) $tier['max_guests']) : null;
                    $duration = max(30, min(360, (int) ($tier['duration_minutes'] ?? 90)));

                    DB::table('restaurant_reservation_duration_tiers')->insertOrIgnore([
                        'restaurant_id' => (int) $row->restaurant_id,
                        'min_guests' => $min,
                        'max_guests' => $max,
                        'duration_minutes' => $duration,
                        'sort_order' => $idx,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            Schema::table('restaurants', function (Blueprint $table): void {
                $table->dropColumn('reservation_duration_tiers');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('restaurants', 'reservation_duration_tiers')) {
            Schema::table('restaurants', function (Blueprint $table): void {
                $table->json('reservation_duration_tiers')->nullable()->after('reservation_duration_minutes');
            });
        }

        if (Schema::hasTable('restaurant_reservation_duration_tiers')) {
            $grouped = DB::table('restaurant_reservation_duration_tiers')
                ->orderBy('sort_order')
                ->orderBy('min_guests')
                ->get()
                ->groupBy('restaurant_id');

            foreach ($grouped as $restaurantId => $rows) {
                $tiers = $rows->map(static fn (object $r): array => [
                    'min_guests' => (int) $r->min_guests,
                    'max_guests' => $r->max_guests !== null ? (int) $r->max_guests : null,
                    'duration_minutes' => (int) $r->duration_minutes,
                ])->values()->all();

                DB::table('restaurants')
                    ->where('restaurant_id', (int) $restaurantId)
                    ->update([
                        'reservation_duration_tiers' => json_encode($tiers, JSON_UNESCAPED_SLASHES),
                    ]);
            }
        }

        Schema::dropIfExists('restaurant_reservation_duration_tiers');
    }
};
