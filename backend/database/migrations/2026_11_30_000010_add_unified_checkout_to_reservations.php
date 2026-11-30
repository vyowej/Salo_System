<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            if (! Schema::hasColumn('reservations', 'checkout_id')) {
                $table->unsignedBigInteger('checkout_id')->nullable()->after('restaurant_id');
                $table->index('checkout_id', 'idx_reservations_checkout');
                $table->foreign('checkout_id', 'fk_reservations_checkout')
                    ->references('checkout_id')
                    ->on('checkouts')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('reservations', 'booking_fee_amount')) {
                $table->decimal('booking_fee_amount', 10, 2)->default(0.00)->after('service_fee');
            }

            if (! Schema::hasColumn('reservations', 'preorder_amount')) {
                $table->decimal('preorder_amount', 10, 2)->default(0.00)->after('booking_fee_amount');
            }

            if (! Schema::hasColumn('reservations', 'checkout_total_amount')) {
                $table->decimal('checkout_total_amount', 10, 2)->default(0.00)->after('preorder_amount');
            }

            if (! Schema::hasColumn('reservations', 'hold_expires_at')) {
                $table->dateTime('hold_expires_at')->nullable()->after('expired_at');
                $table->index('hold_expires_at', 'idx_reservations_hold_expires_at');
            }

            if (! Schema::hasColumn('reservations', 'pricing_snapshot')) {
                $table->json('pricing_snapshot')->nullable()->after('hold_expires_at');
            }
        });

        // Extend payment_allocations.allocation_type to track booking fees independently
        DB::statement("
            ALTER TABLE `payment_allocations`
            MODIFY COLUMN `allocation_type` ENUM(
                'order_payment',
                'reservation_payment',
                'order_refund',
                'reservation_refund',
                'reservation_booking_fee',
                'reservation_booking_fee_refund'
            ) DEFAULT NULL
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE `payment_allocations`
            MODIFY COLUMN `allocation_type` ENUM(
                'order_payment',
                'reservation_payment',
                'order_refund',
                'reservation_refund'
            ) DEFAULT NULL
        ");

        Schema::table('reservations', function (Blueprint $table): void {
            if (Schema::hasColumn('reservations', 'checkout_id')) {
                $table->dropForeign('fk_reservations_checkout');
                $table->dropIndex('idx_reservations_checkout');
                $table->dropColumn('checkout_id');
            }
            if (Schema::hasColumn('reservations', 'hold_expires_at')) {
                $table->dropIndex('idx_reservations_hold_expires_at');
                $table->dropColumn('hold_expires_at');
            }
            foreach (['booking_fee_amount', 'preorder_amount', 'checkout_total_amount', 'pricing_snapshot'] as $col) {
                if (Schema::hasColumn('reservations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
