<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rider_available_days')) {
            Schema::create('rider_available_days', function (Blueprint $table): void {
                $table->unsignedBigInteger('rider_id');
                $table->enum('day_of_week', ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']);
                $table->primary(['rider_id', 'day_of_week']);
                $table->index('day_of_week', 'idx_rad_day');
                $table->foreign('rider_id', 'fk_rad_rider')
                    ->references('rider_id')
                    ->on('riders')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rider_preferred_shifts')) {
            Schema::create('rider_preferred_shifts', function (Blueprint $table): void {
                $table->unsignedBigInteger('rider_id');
                $table->enum('shift_window', ['breakfast', 'lunch', 'afternoon', 'dinner', 'late_night', 'flexible']);
                $table->primary(['rider_id', 'shift_window']);
                $table->index('shift_window', 'idx_rps_shift');
                $table->foreign('rider_id', 'fk_rps_rider')
                    ->references('rider_id')
                    ->on('riders')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rider_preferred_hubs')) {
            Schema::create('rider_preferred_hubs', function (Blueprint $table): void {
                $table->id('rider_hub_id');
                $table->unsignedBigInteger('rider_id');
                $table->string('hub_name', 100);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->unique(['rider_id', 'hub_name'], 'uk_rph_rider_hub');
                $table->index(['rider_id', 'sort_order'], 'idx_rph_rider_sort');
                $table->foreign('rider_id', 'fk_rph_rider')
                    ->references('rider_id')
                    ->on('riders')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rider_schedule_request_days')) {
            Schema::create('rider_schedule_request_days', function (Blueprint $table): void {
                $table->unsignedBigInteger('schedule_request_id');
                $table->enum('scope', ['previous', 'requested']);
                $table->enum('day_of_week', ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']);
                $table->primary(['schedule_request_id', 'scope', 'day_of_week'], 'pk_rsrd');
                $table->foreign('schedule_request_id', 'fk_rsrd_request')
                    ->references('schedule_request_id')
                    ->on('rider_schedule_change_requests')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rider_schedule_request_shifts')) {
            Schema::create('rider_schedule_request_shifts', function (Blueprint $table): void {
                $table->unsignedBigInteger('schedule_request_id');
                $table->enum('scope', ['previous', 'requested']);
                $table->enum('shift_window', ['breakfast', 'lunch', 'afternoon', 'dinner', 'late_night', 'flexible']);
                $table->primary(['schedule_request_id', 'scope', 'shift_window'], 'pk_rsrs');
                $table->foreign('schedule_request_id', 'fk_rsrs_request')
                    ->references('schedule_request_id')
                    ->on('rider_schedule_change_requests')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('rider_schedule_request_hubs')) {
            Schema::create('rider_schedule_request_hubs', function (Blueprint $table): void {
                $table->id('request_hub_id');
                $table->unsignedBigInteger('schedule_request_id');
                $table->enum('scope', ['previous', 'requested']);
                $table->string('hub_name', 100);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->unique(['schedule_request_id', 'scope', 'hub_name'], 'uk_rsrh_req_scope_hub');
                $table->index(['schedule_request_id', 'scope', 'sort_order'], 'idx_rsrh_req_scope_sort');
                $table->foreign('schedule_request_id', 'fk_rsrh_request')
                    ->references('schedule_request_id')
                    ->on('rider_schedule_change_requests')
                    ->cascadeOnDelete();
            });
        }

        // Backfill existing riders data before dropping legacy non-atomic columns
        $validDays = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
        $validShifts = ['breakfast', 'lunch', 'afternoon', 'dinner', 'late_night', 'flexible'];

        if (
            Schema::hasColumn('riders', 'available_days')
            || Schema::hasColumn('riders', 'preferred_shifts')
            || Schema::hasColumn('riders', 'preferred_hubs')
        ) {
            $riders = DB::table('riders')->get();
            foreach ($riders as $rider) {
                $rid = (int) $rider->rider_id;

                if (property_exists($rider, 'available_days') && $rider->available_days !== null && trim((string) $rider->available_days) !== '') {
                    $days = array_values(array_unique(array_filter(
                        array_map(static fn (string $v): string => strtolower(trim($v)), explode(',', (string) $rider->available_days)),
                        static fn (string $v): bool => in_array($v, $validDays, true),
                    )));
                    foreach ($days as $day) {
                        DB::table('rider_available_days')->insertOrIgnore([
                            'rider_id' => $rid,
                            'day_of_week' => $day,
                        ]);
                    }
                }

                if (property_exists($rider, 'preferred_shifts') && $rider->preferred_shifts !== null && trim((string) $rider->preferred_shifts) !== '') {
                    $shifts = array_values(array_unique(array_filter(
                        array_map(static fn (string $v): string => strtolower(trim($v)), explode(',', (string) $rider->preferred_shifts)),
                        static fn (string $v): bool => in_array($v, $validShifts, true),
                    )));
                    foreach ($shifts as $shift) {
                        DB::table('rider_preferred_shifts')->insertOrIgnore([
                            'rider_id' => $rid,
                            'shift_window' => $shift,
                        ]);
                    }
                }

                if (property_exists($rider, 'preferred_hubs') && $rider->preferred_hubs !== null && trim((string) $rider->preferred_hubs) !== '') {
                    $hubs = array_values(array_unique(array_filter(
                        array_map('trim', explode(',', (string) $rider->preferred_hubs)),
                        static fn (string $v): bool => $v !== '',
                    )));
                    foreach ($hubs as $idx => $hub) {
                        DB::table('rider_preferred_hubs')->insertOrIgnore([
                            'rider_id' => $rid,
                            'hub_name' => mb_substr($hub, 0, 100),
                            'sort_order' => $idx,
                        ]);
                    }
                }
            }
        }

        // Backfill existing rider_schedule_change_requests before dropping legacy columns
        if (Schema::hasTable('rider_schedule_change_requests') && Schema::hasColumn('rider_schedule_change_requests', 'requested_available_days')) {
            $requests = DB::table('rider_schedule_change_requests')->get();
            foreach ($requests as $req) {
                $reqId = (int) $req->schedule_request_id;
                foreach (['previous', 'requested'] as $scope) {
                    $daysCol = "{$scope}_available_days";
                    $shiftsCol = "{$scope}_preferred_shifts";
                    $hubsCol = "{$scope}_preferred_hubs";

                    if (property_exists($req, $daysCol) && $req->{$daysCol} !== null && trim((string) $req->{$daysCol}) !== '') {
                        $days = array_values(array_unique(array_filter(
                            array_map(static fn (string $v): string => strtolower(trim($v)), explode(',', (string) $req->{$daysCol})),
                            static fn (string $v): bool => in_array($v, $validDays, true),
                        )));
                        foreach ($days as $day) {
                            DB::table('rider_schedule_request_days')->insertOrIgnore([
                                'schedule_request_id' => $reqId,
                                'scope' => $scope,
                                'day_of_week' => $day,
                            ]);
                        }
                    }

                    if (property_exists($req, $shiftsCol) && $req->{$shiftsCol} !== null && trim((string) $req->{$shiftsCol}) !== '') {
                        $shifts = array_values(array_unique(array_filter(
                            array_map(static fn (string $v): string => strtolower(trim($v)), explode(',', (string) $req->{$shiftsCol})),
                            static fn (string $v): bool => in_array($v, $validShifts, true),
                        )));
                        foreach ($shifts as $shift) {
                            DB::table('rider_schedule_request_shifts')->insertOrIgnore([
                                'schedule_request_id' => $reqId,
                                'scope' => $scope,
                                'shift_window' => $shift,
                            ]);
                        }
                    }

                    if (property_exists($req, $hubsCol) && $req->{$hubsCol} !== null && trim((string) $req->{$hubsCol}) !== '') {
                        $hubs = array_values(array_unique(array_filter(
                            array_map('trim', explode(',', (string) $req->{$hubsCol})),
                            static fn (string $v): bool => $v !== '',
                        )));
                        foreach ($hubs as $idx => $hub) {
                            DB::table('rider_schedule_request_hubs')->insertOrIgnore([
                                'schedule_request_id' => $reqId,
                                'scope' => $scope,
                                'hub_name' => mb_substr($hub, 0, 100),
                                'sort_order' => $idx,
                            ]);
                        }
                    }
                }
            }
        }

        // Drop legacy non-atomic columns
        $riderDropCols = array_values(array_filter(
            ['available_days', 'preferred_shifts', 'preferred_hubs'],
            static fn (string $col): bool => Schema::hasColumn('riders', $col),
        ));
        if ($riderDropCols !== []) {
            Schema::table('riders', function (Blueprint $table) use ($riderDropCols): void {
                $table->dropColumn($riderDropCols);
            });
        }

        if (Schema::hasTable('rider_schedule_change_requests')) {
            $reqDropCols = array_values(array_filter(
                [
                    'previous_available_days',
                    'previous_preferred_shifts',
                    'previous_preferred_hubs',
                    'requested_available_days',
                    'requested_preferred_shifts',
                    'requested_preferred_hubs',
                ],
                static fn (string $col): bool => Schema::hasColumn('rider_schedule_change_requests', $col),
            ));
            if ($reqDropCols !== []) {
                Schema::table('rider_schedule_change_requests', function (Blueprint $table) use ($reqDropCols): void {
                    $table->dropColumn($reqDropCols);
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('riders', 'preferred_hubs')) {
            Schema::table('riders', function (Blueprint $table): void {
                $table->string('preferred_hubs', 255)->nullable()->after('base_city_id');
            });
        }
        if (! Schema::hasColumn('riders', 'preferred_shifts')) {
            DB::statement("ALTER TABLE `riders` ADD COLUMN `preferred_shifts` SET('breakfast','lunch','afternoon','dinner','late_night','flexible') DEFAULT NULL AFTER `profile_photo`");
        }
        if (! Schema::hasColumn('riders', 'available_days')) {
            DB::statement("ALTER TABLE `riders` ADD COLUMN `available_days` SET('mon','tue','wed','thu','fri','sat','sun') DEFAULT NULL AFTER `preferred_shifts`");
        }

        if (Schema::hasTable('rider_available_days')) {
            $byRider = DB::table('rider_available_days')->get()->groupBy('rider_id');
            foreach ($byRider as $riderId => $rows) {
                DB::table('riders')->where('rider_id', $riderId)->update([
                    'available_days' => $rows->pluck('day_of_week')->implode(','),
                ]);
            }
        }
        if (Schema::hasTable('rider_preferred_shifts')) {
            $byRider = DB::table('rider_preferred_shifts')->get()->groupBy('rider_id');
            foreach ($byRider as $riderId => $rows) {
                DB::table('riders')->where('rider_id', $riderId)->update([
                    'preferred_shifts' => $rows->pluck('shift_window')->implode(','),
                ]);
            }
        }
        if (Schema::hasTable('rider_preferred_hubs')) {
            $byRider = DB::table('rider_preferred_hubs')->orderBy('sort_order')->get()->groupBy('rider_id');
            foreach ($byRider as $riderId => $rows) {
                DB::table('riders')->where('rider_id', $riderId)->update([
                    'preferred_hubs' => $rows->pluck('hub_name')->implode(', '),
                ]);
            }
        }

        if (Schema::hasTable('rider_schedule_change_requests') && ! Schema::hasColumn('rider_schedule_change_requests', 'requested_available_days')) {
            Schema::table('rider_schedule_change_requests', function (Blueprint $table): void {
                $table->string('previous_available_days', 100)->nullable()->after('status');
                $table->string('previous_preferred_shifts', 150)->nullable()->after('previous_available_days');
                $table->string('previous_preferred_hubs', 255)->nullable()->after('previous_preferred_shifts');
                $table->string('requested_available_days', 100)->default('')->after('previous_effective_date');
                $table->string('requested_preferred_shifts', 150)->default('')->after('requested_available_days');
                $table->string('requested_preferred_hubs', 255)->nullable()->after('requested_preferred_shifts');
            });

            if (Schema::hasTable('rider_schedule_request_days')) {
                $grouped = DB::table('rider_schedule_request_days')->get()->groupBy(fn (object $r): string => "{$r->schedule_request_id}:{$r->scope}");
                foreach ($grouped as $key => $rows) {
                    [$reqId, $scope] = explode(':', (string) $key, 2);
                    DB::table('rider_schedule_change_requests')
                        ->where('schedule_request_id', (int) $reqId)
                        ->update(["{$scope}_available_days" => $rows->pluck('day_of_week')->implode(',')]);
                }
            }
            if (Schema::hasTable('rider_schedule_request_shifts')) {
                $grouped = DB::table('rider_schedule_request_shifts')->get()->groupBy(fn (object $r): string => "{$r->schedule_request_id}:{$r->scope}");
                foreach ($grouped as $key => $rows) {
                    [$reqId, $scope] = explode(':', (string) $key, 2);
                    DB::table('rider_schedule_change_requests')
                        ->where('schedule_request_id', (int) $reqId)
                        ->update(["{$scope}_preferred_shifts" => $rows->pluck('shift_window')->implode(',')]);
                }
            }
            if (Schema::hasTable('rider_schedule_request_hubs')) {
                $grouped = DB::table('rider_schedule_request_hubs')->orderBy('sort_order')->get()->groupBy(fn (object $r): string => "{$r->schedule_request_id}:{$r->scope}");
                foreach ($grouped as $key => $rows) {
                    [$reqId, $scope] = explode(':', (string) $key, 2);
                    DB::table('rider_schedule_change_requests')
                        ->where('schedule_request_id', (int) $reqId)
                        ->update(["{$scope}_preferred_hubs" => $rows->pluck('hub_name')->implode(', ')]);
                }
            }
        }

        Schema::dropIfExists('rider_schedule_request_hubs');
        Schema::dropIfExists('rider_schedule_request_shifts');
        Schema::dropIfExists('rider_schedule_request_days');
        Schema::dropIfExists('rider_preferred_hubs');
        Schema::dropIfExists('rider_preferred_shifts');
        Schema::dropIfExists('rider_available_days');
    }
};
