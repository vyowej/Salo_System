<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('call_logs') || ! Schema::hasColumn('call_logs', 'customer_was_offline')) {
            return;
        }

        Schema::table('call_logs', function (Blueprint $table): void {
            $table->boolean('customer_was_offline')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('call_logs') || ! Schema::hasColumn('call_logs', 'customer_was_offline')) {
            return;
        }

        Schema::table('call_logs', function (Blueprint $table): void {
            $table->boolean('customer_was_offline')->default(false)->change();
        });
    }
};
