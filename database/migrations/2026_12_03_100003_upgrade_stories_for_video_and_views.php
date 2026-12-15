<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stories', function (Blueprint $table) {
            $table->string('image')->nullable()->change();
            $table->string('media_path')->nullable()->after('image');
            $table->string('processed_path')->nullable()->after('media_path');
            $table->string('media_type', 16)->default('image')->after('processed_path');
            $table->string('processing_status', 20)->default('ready')->after('media_type');
            $table->string('storage_disk', 30)->default('public')->after('processing_status');
            $table->unsignedSmallInteger('duration_seconds')->nullable()->after('storage_disk');
            $table->unsignedBigInteger('file_size_bytes')->nullable()->after('duration_seconds');

            $table->index(['processing_status', 'expires_at']);
        });

        DB::table('stories')->whereNull('media_path')->update([
            'media_path' => DB::raw('image'),
            'media_type' => 'image',
            'processing_status' => 'ready',
        ]);

        Schema::create('story_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_id')->constrained('stories')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('session_id', 100)->nullable();
            $table->timestamp('viewed_at')->useCurrent();

            $table->unique(['story_id', 'user_id']);
            $table->index(['story_id', 'session_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_views');

        Schema::table('stories', function (Blueprint $table) {
            $table->dropIndex(['processing_status', 'expires_at']);
            $table->dropColumn([
                'media_path',
                'processed_path',
                'media_type',
                'processing_status',
                'storage_disk',
                'duration_seconds',
                'file_size_bytes',
            ]);
        });
    }
};
