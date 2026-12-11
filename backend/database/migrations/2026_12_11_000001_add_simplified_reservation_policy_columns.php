<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table): void {
            if (! Schema::hasColumn('restaurants', 'reservation_overtime_fee_per_hour')) {
                $table->decimal('reservation_overtime_fee_per_hour', 10, 2)
                    ->default(100.00)
                    ->after('reservation_service_fee');
            }
        });

        Schema::table('reservations', function (Blueprint $table): void {
            if (! Schema::hasColumn('reservations', 'overtime_minutes')) {
                $table->unsignedInteger('overtime_minutes')
                    ->default(0)
                    ->after('duration_minutes');
            }

            if (! Schema::hasColumn('reservations', 'overtime_fee')) {
                $table->decimal('overtime_fee', 10, 2)
                    ->default(0.00)
                    ->after('overtime_minutes');
            }

            if (! Schema::hasColumn('reservations', 'overtime_fee_per_hour_snapshot')) {
                $table->decimal('overtime_fee_per_hour_snapshot', 10, 2)
                    ->default(100.00)
                    ->after('overtime_fee');
            }

            if (! Schema::hasColumn('reservations', 'confirmation_prompt_sent_at')) {
                $table->timestamp('confirmation_prompt_sent_at')
                    ->nullable()
                    ->after('reminder_sent_at');
            }

            if (! Schema::hasColumn('reservations', 'attendance_status')) {
                $table->enum('attendance_status', ['unconfirmed', 'confirmed', 'auto_confirmed', 'cancelled'])
                    ->default('unconfirmed')
                    ->after('confirmation_prompt_sent_at');
            }

            if (! Schema::hasColumn('reservations', 'attendance_confirmed_at')) {
                $table->timestamp('attendance_confirmed_at')
                    ->nullable()
                    ->after('attendance_status');
            }

            if (! Schema::hasColumn('reservations', 'arrival_reminder_sent_at')) {
                $table->timestamp('arrival_reminder_sent_at')
                    ->nullable()
                    ->after('attendance_confirmed_at');
            }

            if (! Schema::hasColumn('reservations', 'has_unpaid_preorder_default')) {
                $table->boolean('has_unpaid_preorder_default')
                    ->default(false)
                    ->after('arrival_reminder_sent_at');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'is_reservation_flagged')) {
                $table->boolean('is_reservation_flagged')
                    ->default(false)
                    ->after('account_status');
            }

            if (! Schema::hasColumn('users', 'no_show_flag_count')) {
                $table->unsignedInteger('no_show_flag_count')
                    ->default(0)
                    ->after('is_reservation_flagged');
            }

            if (! Schema::hasColumn('users', 'reservation_flagged_at')) {
                $table->timestamp('reservation_flagged_at')
                    ->nullable()
                    ->after('no_show_flag_count');
            }

            if (! Schema::hasColumn('users', 'reservation_flag_reason')) {
                $table->string('reservation_flag_reason', 255)
                    ->nullable()
                    ->after('reservation_flagged_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            foreach (['reservation_flag_reason', 'reservation_flagged_at', 'no_show_flag_count', 'is_reservation_flagged'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('reservations', function (Blueprint $table): void {
            foreach ([
                'has_unpaid_preorder_default',
                'arrival_reminder_sent_at',
                'attendance_confirmed_at',
                'attendance_status',
                'confirmation_prompt_sent_at',
                'overtime_fee_per_hour_snapshot',
                'overtime_fee',
                'overtime_minutes',
            ] as $col) {
                if (Schema::hasColumn('reservations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('restaurants', function (Blueprint $table): void {
            if (Schema::hasColumn('restaurants', 'reservation_overtime_fee_per_hour')) {
                $table->dropColumn('reservation_overtime_fee_per_hour');
            }
        });
    }
};
