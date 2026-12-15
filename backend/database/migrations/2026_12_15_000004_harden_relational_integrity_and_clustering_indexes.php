<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. cities: composite unique key so platform_service_areas can enforce city_id <-> province_id
        if (Schema::hasTable('cities') && ! $this->hasIndex('cities', 'uk_cities_id_province')) {
            Schema::table('cities', function (Blueprint $table): void {
                $table->unique(['city_id', 'province_id'], 'uk_cities_id_province');
            });
        }

        // 2. platform_service_areas: composite FK (city_id, province_id) + CHECK matching area_level
        if (Schema::hasTable('platform_service_areas')) {
            if (! $this->hasIndex('platform_service_areas', 'idx_platform_service_areas_city_province')) {
                Schema::table('platform_service_areas', function (Blueprint $table): void {
                    $table->index(['city_id', 'province_id'], 'idx_platform_service_areas_city_province');
                });
            }

            if (! $this->hasForeignKey('platform_service_areas', 'fk_platform_sa_city_province')) {
                Schema::table('platform_service_areas', function (Blueprint $table): void {
                    $table->foreign(['city_id', 'province_id'], 'fk_platform_sa_city_province')
                        ->references(['city_id', 'province_id'])
                        ->on('cities');
                });
            }

            if (! $this->hasCheckConstraint('platform_service_areas', 'chk_platform_sa_level_match')) {
                DB::statement(
                    "ALTER TABLE `platform_service_areas` ADD CONSTRAINT `chk_platform_sa_level_match` CHECK ("
                    ."(`area_level` = 'province' AND `city_id` IS NULL AND `barangay_id` IS NULL) OR "
                    ."(`area_level` = 'city' AND `city_id` IS NOT NULL AND `barangay_id` IS NULL) OR "
                    ."(`area_level` = 'barangay' AND `city_id` IS NOT NULL AND `barangay_id` IS NOT NULL)"
                    .')'
                );
            }
        }

        // 3. menu_items: tighten published_menu_category_id FK to also enforce same restaurant_id
        if (Schema::hasTable('menu_items') && Schema::hasColumn('menu_items', 'published_menu_category_id')) {
            if ($this->hasForeignKey('menu_items', 'fk_menu_items_published_category')) {
                Schema::table('menu_items', function (Blueprint $table): void {
                    $table->dropForeign('fk_menu_items_published_category');
                });
            }

            if (! $this->hasIndex('menu_items', 'idx_menu_items_published_category_rest')) {
                Schema::table('menu_items', function (Blueprint $table): void {
                    $table->index(['published_menu_category_id', 'restaurant_id'], 'idx_menu_items_published_category_rest');
                });
            }

            if (! $this->hasForeignKey('menu_items', 'fk_menu_items_published_category')) {
                Schema::table('menu_items', function (Blueprint $table): void {
                    $table->foreign(['published_menu_category_id', 'restaurant_id'], 'fk_menu_items_published_category')
                        ->references(['menu_category_id', 'restaurant_id'])
                        ->on('menu_categories');
                });
            }
        }

        // 4. Analytical & data-clustering indexes
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table): void {
                if (! $this->hasIndex('orders', 'idx_orders_status_placed')) {
                    $table->index(['order_status', 'placed_at'], 'idx_orders_status_placed');
                }
                if (! $this->hasIndex('orders', 'idx_orders_customer_status_placed')) {
                    $table->index(['customer_id', 'order_status', 'placed_at'], 'idx_orders_customer_status_placed');
                }
                if (! $this->hasIndex('orders', 'idx_orders_restaurant_status_placed')) {
                    $table->index(['restaurant_id', 'order_status', 'placed_at'], 'idx_orders_restaurant_status_placed');
                }
            });
        }

        if (Schema::hasTable('deliveries') && ! $this->hasIndex('deliveries', 'idx_deliveries_rider_status_delivered')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->index(['rider_id', 'delivery_status', 'delivered_at'], 'idx_deliveries_rider_status_delivered');
            });
        }

        if (Schema::hasTable('payments') && ! $this->hasIndex('payments', 'idx_payments_type_status_paid')) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->index(['payment_type', 'payment_status', 'paid_at'], 'idx_payments_type_status_paid');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payments') && $this->hasIndex('payments', 'idx_payments_type_status_paid')) {
            Schema::table('payments', fn (Blueprint $table) => $table->dropIndex('idx_payments_type_status_paid'));
        }

        if (Schema::hasTable('deliveries') && $this->hasIndex('deliveries', 'idx_deliveries_rider_status_delivered')) {
            Schema::table('deliveries', fn (Blueprint $table) => $table->dropIndex('idx_deliveries_rider_status_delivered'));
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table): void {
                if ($this->hasIndex('orders', 'idx_orders_restaurant_status_placed')) {
                    $table->dropIndex('idx_orders_restaurant_status_placed');
                }
                if ($this->hasIndex('orders', 'idx_orders_customer_status_placed')) {
                    $table->dropIndex('idx_orders_customer_status_placed');
                }
                if ($this->hasIndex('orders', 'idx_orders_status_placed')) {
                    $table->dropIndex('idx_orders_status_placed');
                }
            });
        }

        if (Schema::hasTable('menu_items')) {
            if ($this->hasForeignKey('menu_items', 'fk_menu_items_published_category')) {
                Schema::table('menu_items', fn (Blueprint $table) => $table->dropForeign('fk_menu_items_published_category'));
            }
            if ($this->hasIndex('menu_items', 'idx_menu_items_published_category_rest')) {
                Schema::table('menu_items', fn (Blueprint $table) => $table->dropIndex('idx_menu_items_published_category_rest'));
            }
            Schema::table('menu_items', function (Blueprint $table): void {
                $table->foreign('published_menu_category_id', 'fk_menu_items_published_category')
                    ->references('menu_category_id')
                    ->on('menu_categories')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('platform_service_areas')) {
            if ($this->hasCheckConstraint('platform_service_areas', 'chk_platform_sa_level_match')) {
                DB::statement('ALTER TABLE `platform_service_areas` DROP CONSTRAINT `chk_platform_sa_level_match`');
            }
            if ($this->hasForeignKey('platform_service_areas', 'fk_platform_sa_city_province')) {
                Schema::table('platform_service_areas', fn (Blueprint $table) => $table->dropForeign('fk_platform_sa_city_province'));
            }
            if ($this->hasIndex('platform_service_areas', 'idx_platform_service_areas_city_province')) {
                Schema::table('platform_service_areas', fn (Blueprint $table) => $table->dropIndex('idx_platform_service_areas_city_province'));
            }
        }

        if (Schema::hasTable('cities') && $this->hasIndex('cities', 'uk_cities_id_province')) {
            Schema::table('cities', fn (Blueprint $table) => $table->dropUnique('uk_cities_id_province'));
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        $database = DB::getDatabaseName();

        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', $table)
            ->where('INDEX_NAME', $indexName)
            ->exists();
    }

    private function hasForeignKey(string $table, string $constraintName): bool
    {
        $database = DB::getDatabaseName();

        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', $database)
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_TYPE', 'FOREIGN KEY')
            ->where('CONSTRAINT_NAME', $constraintName)
            ->exists();
    }

    private function hasCheckConstraint(string $table, string $constraintName): bool
    {
        $database = DB::getDatabaseName();

        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', $database)
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->where('CONSTRAINT_NAME', $constraintName)
            ->exists();
    }
};
