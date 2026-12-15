<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_upgrade_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('requested_role', 32); // vendor, delivery, delivery_manager
            $table->string('status', 24)->default('pending'); // pending, under_review, approved, rejected
            $table->json('payload')->nullable();
            $table->string('identity_document')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['requested_role', 'status']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('role_upgrade_request_id')
                ->nullable()
                ->after('order_id')
                ->constrained('role_upgrade_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropForeign(['role_upgrade_request_id']);
            $table->dropColumn('role_upgrade_request_id');
        });

        Schema::dropIfExists('role_upgrade_requests');
    }
};
