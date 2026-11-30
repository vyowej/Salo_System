<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('table_combinations')) {
            Schema::create('table_combinations', function (Blueprint $table): void {
                $table->id('combination_id');
                $table->unsignedBigInteger('restaurant_id');
                $table->string('combination_name', 120)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->foreign('restaurant_id')
                    ->references('restaurant_id')
                    ->on('restaurants')
                    ->onDelete('cascade');
                $table->index(['restaurant_id', 'is_active'], 'idx_tc_rest_active');
            });
        }

        if (! Schema::hasTable('table_combination_items')) {
            Schema::create('table_combination_items', function (Blueprint $table): void {
                $table->id('combination_item_id');
                $table->unsignedBigInteger('combination_id');
                $table->unsignedBigInteger('table_id');
                $table->timestamps();

                $table->foreign('combination_id')
                    ->references('combination_id')
                    ->on('table_combinations')
                    ->onDelete('cascade');
                $table->foreign('table_id')
                    ->references('table_id')
                    ->on('restaurant_tables')
                    ->onDelete('cascade');
                $table->unique(['combination_id', 'table_id'], 'uq_tci_comb_table');
                $table->index('table_id', 'idx_tci_table');
            });
        }

        if (! Schema::hasTable('reservation_tables')) {
            Schema::create('reservation_tables', function (Blueprint $table): void {
                $table->id('reservation_table_id');
                $table->unsignedBigInteger('reservation_id');
                $table->unsignedBigInteger('table_id');
                $table->timestamps();

                $table->foreign('reservation_id')
                    ->references('reservation_id')
                    ->on('reservations')
                    ->onDelete('cascade');
                $table->foreign('table_id')
                    ->references('table_id')
                    ->on('restaurant_tables')
                    ->onDelete('cascade');
                $table->unique(['reservation_id', 'table_id'], 'uq_rt_res_table');
                $table->index('table_id', 'idx_rt_table');
            });
        }

        Schema::table('reservations', function (Blueprint $table): void {
            if (! Schema::hasColumn('reservations', 'table_combination_id')) {
                $table->unsignedBigInteger('table_combination_id')->nullable()->after('table_id');
                $table->foreign('table_combination_id')
                    ->references('combination_id')
                    ->on('table_combinations')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            if (Schema::hasColumn('reservations', 'table_combination_id')) {
                $table->dropForeign(['table_combination_id']);
                $table->dropColumn('table_combination_id');
            }
        });

        Schema::dropIfExists('reservation_tables');
        Schema::dropIfExists('table_combination_items');
        Schema::dropIfExists('table_combinations');
    }
};
