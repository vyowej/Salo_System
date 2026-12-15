<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. call_logs: customer_id is transitively determined by order_id -> orders.customer_id
        if (Schema::hasTable('call_logs') && Schema::hasColumn('call_logs', 'customer_id')) {
            Schema::table('call_logs', function (Blueprint $table): void {
                $table->dropForeign('fk_call_logs_customer');
                $table->dropIndex('idx_call_logs_customer_created');
                $table->dropColumn('customer_id');
            });
        }

        // 2. conversations: customer_id is transitively determined by order_id -> orders.customer_id
        if (Schema::hasTable('conversations') && Schema::hasColumn('conversations', 'customer_id')) {
            Schema::table('conversations', function (Blueprint $table): void {
                $table->dropForeign('fk_conversations_customer');
                $table->dropIndex('idx_conversations_customer');
                $table->dropColumn('customer_id');
            });
        }

        // 3. waiting_requests: customer_id is transitively determined by order_id -> orders.customer_id
        if (Schema::hasTable('waiting_requests') && Schema::hasColumn('waiting_requests', 'customer_id')) {
            Schema::table('waiting_requests', function (Blueprint $table): void {
                $table->dropForeign('fk_waiting_requests_customer');
                $table->dropIndex('fk_waiting_requests_customer');
                $table->dropColumn('customer_id');
            });
        }

        // 4. customer_incidents: user_id is transitively determined by order_id -> orders.customer_id
        if (Schema::hasTable('customer_incidents') && Schema::hasColumn('customer_incidents', 'user_id')) {
            Schema::table('customer_incidents', function (Blueprint $table): void {
                $table->dropForeign('fk_customer_incidents_user');
                $table->dropIndex('idx_customer_incidents_user_created');
                $table->dropColumn('user_id');
            });
        }

        // 5. rider_support_tickets: user_id is transitively determined by rider_id -> riders.user_id
        if (Schema::hasTable('rider_support_tickets') && Schema::hasColumn('rider_support_tickets', 'user_id')) {
            Schema::table('rider_support_tickets', function (Blueprint $table): void {
                $table->dropForeign('fk_rider_support_user');
                $table->dropIndex('fk_rider_support_user');
                $table->dropColumn('user_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('call_logs') && ! Schema::hasColumn('call_logs', 'customer_id')) {
            Schema::table('call_logs', function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable()->after('rider_id');
            });
            DB::statement('UPDATE `call_logs` cl JOIN `orders` o ON o.order_id = cl.order_id SET cl.customer_id = o.customer_id');
            Schema::table('call_logs', function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable(false)->change();
                $table->index(['customer_id', 'created_at'], 'idx_call_logs_customer_created');
                $table->foreign('customer_id', 'fk_call_logs_customer')
                    ->references('user_id')->on('users')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('conversations') && ! Schema::hasColumn('conversations', 'customer_id')) {
            Schema::table('conversations', function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable()->after('order_id');
            });
            DB::statement('UPDATE `conversations` c JOIN `orders` o ON o.order_id = c.order_id SET c.customer_id = o.customer_id');
            Schema::table('conversations', function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable(false)->change();
                $table->index(['customer_id', 'updated_at'], 'idx_conversations_customer');
                $table->foreign('customer_id', 'fk_conversations_customer')
                    ->references('user_id')->on('users')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('waiting_requests') && ! Schema::hasColumn('waiting_requests', 'customer_id')) {
            Schema::table('waiting_requests', function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable()->after('order_id');
            });
            DB::statement('UPDATE `waiting_requests` wr JOIN `orders` o ON o.order_id = wr.order_id SET wr.customer_id = o.customer_id');
            Schema::table('waiting_requests', function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable(false)->change();
                $table->index('customer_id', 'fk_waiting_requests_customer');
                $table->foreign('customer_id', 'fk_waiting_requests_customer')
                    ->references('user_id')->on('users')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('customer_incidents') && ! Schema::hasColumn('customer_incidents', 'user_id')) {
            Schema::table('customer_incidents', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->after('id');
            });
            DB::statement('UPDATE `customer_incidents` ci JOIN `orders` o ON o.order_id = ci.order_id SET ci.user_id = o.customer_id');
            Schema::table('customer_incidents', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->index(['user_id', 'created_at'], 'idx_customer_incidents_user_created');
                $table->foreign('user_id', 'fk_customer_incidents_user')
                    ->references('user_id')->on('users')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('rider_support_tickets') && ! Schema::hasColumn('rider_support_tickets', 'user_id')) {
            Schema::table('rider_support_tickets', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->after('rider_id');
            });
            DB::statement('UPDATE `rider_support_tickets` rst JOIN `riders` r ON r.rider_id = rst.rider_id SET rst.user_id = r.user_id');
            Schema::table('rider_support_tickets', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->index('user_id', 'fk_rider_support_user');
                $table->foreign('user_id', 'fk_rider_support_user')
                    ->references('user_id')->on('users')->cascadeOnDelete();
            });
        }
    }
};
