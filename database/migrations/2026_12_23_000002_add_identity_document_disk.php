<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('role_upgrade_requests', function (Blueprint $table) {
            $table->string('identity_document_disk', 20)->nullable()->default('public');
        });
    }

    public function down(): void
    {
        Schema::table('role_upgrade_requests', function (Blueprint $table) {
            $table->dropColumn('identity_document_disk');
        });
    }
};
