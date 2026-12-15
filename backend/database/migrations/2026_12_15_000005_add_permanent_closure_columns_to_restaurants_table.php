<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('restaurants')) {
            return;
        }

        Schema::table('restaurants', function (Blueprint $table): void {
            if (! Schema::hasColumn('restaurants', 'permanently_closed_at')) {
                $table->timestamp('permanently_closed_at')->nullable()->after('is_published');
            }
            if (! Schema::hasColumn('restaurants', 'permanent_closure_reason')) {
                $table->string('permanent_closure_reason', 500)->nullable()->after('permanently_closed_at');
            }
            if (! Schema::hasColumn('restaurants', 'closed_by_user_id')) {
                $table->unsignedBigInteger('closed_by_user_id')->nullable()->after('permanent_closure_reason');
                $table->foreign('closed_by_user_id', 'fk_restaurants_closed_by_user')
                    ->references('user_id')
                    ->on('users')
                    ->nullOnDelete()
                    ->restrictOnUpdate();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('restaurants')) {
            return;
        }

        Schema::table('restaurants', function (Blueprint $table): void {
            if (Schema::hasColumn('restaurants', 'closed_by_user_id')) {
                $table->dropForeign('fk_restaurants_closed_by_user');
                $table->dropColumn('closed_by_user_id');
            }
            if (Schema::hasColumn('restaurants', 'permanent_closure_reason')) {
                $table->dropColumn('permanent_closure_reason');
            }
            if (Schema::hasColumn('restaurants', 'permanently_closed_at')) {
                $table->dropColumn('permanently_closed_at');
            }
        });
    }
};
