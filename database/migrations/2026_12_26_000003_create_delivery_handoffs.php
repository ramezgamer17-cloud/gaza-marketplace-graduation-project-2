<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_meeting_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('users');
            $table->foreignId('zone_id')->constrained('delivery_zones');
            $table->foreignId('neighbor_id')->constrained('delivery_zones');
            $table->string('name', 160);
        });
        Schema::create('delivery_handoffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('point_id')->constrained('delivery_meeting_points');
            $table->foreignId('sender_id')->constrained('users');
            $table->foreignId('receiver_id')->constrained('users');
            $table->unsignedInteger('share_cents');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'accepted_at', 'cancelled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_handoffs');
        Schema::dropIfExists('delivery_meeting_points');
    }
};
