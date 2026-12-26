<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_profiles', function (Blueprint $table) {
            $table->decimal('base_latitude', 10, 7)->nullable();
            $table->decimal('base_longitude', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_profiles', fn (Blueprint $table) => $table->dropColumn(['base_latitude', 'base_longitude']));
    }
};
