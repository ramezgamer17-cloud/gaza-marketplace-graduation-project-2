<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('status', 32)->default('pending_confirmation')->change();
        });

        // تحويل الحالات القديمة إلى حالات آلة الحالة الجديدة بسلاسة
        DB::table('orders')->where('status', 'pending')->update(['status' => 'pending_confirmation']);
        DB::table('orders')->where('status', 'ready')->update(['status' => 'ready_for_pickup']);
        DB::table('orders')->where('status', 'shipped')->update(['status' => 'out_for_delivery']);

        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->boolean('is_delivery_enabled')
                ->default(true)
                ->after('delivery_time')
                ->index();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost_price', 10, 2)
                ->default(0)
                ->after('compare_at_price');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 10, 2)
                ->default(0)
                ->after('unit_price');
        });
    }

    public function down(): void
    {
        DB::table('orders')->where('status', 'pending_confirmation')->update(['status' => 'pending']);
        DB::table('orders')->where('status', 'ready_for_pickup')->update(['status' => 'ready']);
        DB::table('orders')->where('status', 'out_for_delivery')->update(['status' => 'shipped']);

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('unit_cost');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('cost_price');
        });

        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->dropColumn('is_delivery_enabled');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->change();
        });
    }
};
