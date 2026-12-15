<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->json('rejected_delivery_company_ids')->nullable()->after('delivery_zone_id');
            $table->json('rejected_delivery_driver_ids')->nullable()->after('rejected_delivery_company_ids');
            $table->timestamp('delivery_accepted_at')->nullable()->after('rejected_delivery_driver_ids');
            $table->string('delivery_rejection_reason')->nullable()->after('delivery_accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'rejected_delivery_company_ids',
                'rejected_delivery_driver_ids',
                'delivery_accepted_at',
                'delivery_rejection_reason',
            ]);
        });
    }
};
