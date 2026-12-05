<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('orders') && !Schema::hasColumn('orders', 'admin_seen_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('admin_seen_at')->nullable();
            });

            // Backfill historical finalized orders as already seen so only new orders trigger notifications
            DB::table('orders')
                ->whereNull('admin_seen_at')
                ->whereNotIn('order_status', ['unconfirmed'])
                ->update(['admin_seen_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'admin_seen_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('admin_seen_at');
            });
        }
    }
};
