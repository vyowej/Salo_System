<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('menu_items')
            || ! Schema::hasTable('menu_categories')
            || ! Schema::hasColumn('menu_items', 'published_menu_category_id')
        ) {
            return;
        }

        $fkExists = DB::selectOne(
            "SELECT CONSTRAINT_NAME
             FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'menu_items'
               AND CONSTRAINT_NAME = 'fk_menu_items_published_category'
               AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
        );

        if ($fkExists) {
            return;
        }

        // Ensure no orphaned references exist before adding the FK constraint
        DB::statement(<<<'SQL'
            UPDATE menu_items mi
            LEFT JOIN menu_categories mc ON mc.menu_category_id = mi.published_menu_category_id
            SET mi.published_menu_category_id = NULL
            WHERE mi.published_menu_category_id IS NOT NULL
              AND mc.menu_category_id IS NULL
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE menu_items
                ADD KEY idx_menu_items_published_category (published_menu_category_id),
                ADD CONSTRAINT fk_menu_items_published_category
                    FOREIGN KEY (published_menu_category_id)
                    REFERENCES menu_categories (menu_category_id)
                    ON DELETE SET NULL
                    ON UPDATE RESTRICT
        SQL);
    }

    public function down(): void
    {
        if (! Schema::hasTable('menu_items')) {
            return;
        }

        $fkExists = DB::selectOne(
            "SELECT CONSTRAINT_NAME
             FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'menu_items'
               AND CONSTRAINT_NAME = 'fk_menu_items_published_category'
               AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
        );

        if ($fkExists) {
            DB::statement('ALTER TABLE menu_items DROP FOREIGN KEY fk_menu_items_published_category');
        }

        if (Schema::hasIndex('menu_items', 'idx_menu_items_published_category')) {
            DB::statement('ALTER TABLE menu_items DROP KEY idx_menu_items_published_category');
        }
    }
};
