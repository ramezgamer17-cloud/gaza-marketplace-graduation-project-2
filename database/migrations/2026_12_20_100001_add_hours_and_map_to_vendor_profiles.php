<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_profiles', function (Blueprint $table) {
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->text('maps_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vendor_profiles', fn (Blueprint $table) => $table->dropColumn(['opens_at', 'closes_at', 'maps_url']));
    }
};
