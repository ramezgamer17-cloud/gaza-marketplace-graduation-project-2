<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->string('fulfilment', 16)->default('delivery');
            $t->unsignedBigInteger('origin_zone_id')->nullable();
            $t->text('pickup_code')->nullable();
            $t->string('waiting_reason')->nullable();
            $t->decimal('express_fee', 10, 2)->default(0);
            $t->index(['delivery_user_id', 'status', 'created_at'], 'driver_queue');
        });
        Schema::table('delivery_profiles', function (Blueprint $t) {
            $t->string('availability')->default('available');
            $t->unsignedSmallInteger('eta_minutes')->default(30);
            $t->json('destinations')->nullable();
            $t->boolean('phone_verified')->default(false);
            $t->timestamp('last_assignment_at')->nullable();
        });
        Schema::table('delivery_companies', function (Blueprint $t) {
            $t->json('pickup_zones')->nullable();
            $t->json('destinations')->nullable();
            $t->time('shift_start')->nullable();
            $t->time('shift_end')->nullable();
        });
        Schema::create('dispatch_history', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('order_id')->index();
            $t->unsignedBigInteger('driver_id')->nullable();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('reason')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('stock_watches', function (Blueprint $t) {
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['product_id', 'user_id']);
        });
        Schema::table('messages', fn (Blueprint $t) => $t->index(['conversation_id', 'id'], 'thread_cursor'));
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $t) => $t->dropIndex('thread_cursor'));
        Schema::dropIfExists('stock_watches');
        Schema::dropIfExists('dispatch_history');
        Schema::table('delivery_companies', fn (Blueprint $t) => $t->dropColumn(['pickup_zones', 'destinations', 'shift_start', 'shift_end']));
        Schema::table('delivery_profiles', fn (Blueprint $t) => $t->dropColumn(['availability', 'eta_minutes', 'destinations', 'phone_verified', 'last_assignment_at']));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex('driver_queue');
            $t->dropColumn(['fulfilment', 'origin_zone_id', 'pickup_code', 'waiting_reason', 'express_fee']);
        });
    }
};
