<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            // في MySQL يجب إزالة المفاتيح الأجنبية قبل حذف الفهرس الفريد المركب ثم إعادتها لاحقاً أو تركها
            Schema::table('conversations', function (Blueprint $table) {
                $table->dropForeign(['customer_id']);
                $table->dropForeign(['vendor_id']);
                $table->dropUnique(['customer_id', 'vendor_id']);
            });

            Schema::table('conversations', function (Blueprint $table) {
                $table->foreignId('customer_id')->nullable()->change();
                $table->foreignId('vendor_id')->nullable()->change();

                $table->foreign('customer_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('vendor_id')->references('id')->on('users')->nullOnDelete();
            });
        } else {
            // SQLite: أعد إنشاء conversations و messages بأمان حتى لا يشير المفتاح الأجنبي إلى conversations_old
            DB::statement('PRAGMA foreign_keys = OFF');
            Schema::rename('messages', 'messages_old');
            Schema::rename('conversations', 'conversations_old');

            Schema::create('conversations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('vendor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();
            });

            Schema::create('messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->text('body');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });

            DB::statement('INSERT INTO conversations (id, customer_id, vendor_id, last_message_at, created_at, updated_at) SELECT id, customer_id, vendor_id, last_message_at, created_at, updated_at FROM conversations_old');
            DB::statement('INSERT INTO messages (id, conversation_id, sender_id, body, read_at, created_at, updated_at) SELECT id, conversation_id, sender_id, body, read_at, created_at, updated_at FROM messages_old');
            Schema::drop('messages_old');
            Schema::drop('conversations_old');
            DB::statement('PRAGMA foreign_keys = ON');
        }

        Schema::table('conversations', function (Blueprint $table) {
            $table->string('channel_type', 32)->default('user_vendor')->after('id');
            $table->foreignId('participant_one_id')->nullable()->after('channel_type')->constrained('users')->cascadeOnDelete();
            $table->foreignId('participant_two_id')->nullable()->after('participant_one_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->after('participant_two_id')->constrained('orders')->nullOnDelete();
            $table->boolean('is_archived')->default(false)->after('last_message_at');
            $table->timestamp('archived_at')->nullable()->after('is_archived');

            $table->index(['channel_type', 'is_archived']);
            $table->index(['participant_one_id', 'last_message_at']);
            $table->index(['participant_two_id', 'last_message_at']);
            $table->index(['order_id', 'channel_type']);
        });

        // ترحيل البيانات السابقة إلى البنية الجديدة
        DB::table('conversations')->whereNull('participant_one_id')->update([
            'participant_one_id' => DB::raw('customer_id'),
            'participant_two_id' => DB::raw('vendor_id'),
            'channel_type' => 'user_vendor',
        ]);

        Schema::table('messages', function (Blueprint $table) {
            $table->string('attachment_path')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('attachment_path');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropForeign(['participant_one_id']);
            $table->dropForeign(['participant_two_id']);
            $table->dropForeign(['order_id']);
            $table->dropIndex(['channel_type', 'is_archived']);
            $table->dropIndex(['participant_one_id', 'last_message_at']);
            $table->dropIndex(['participant_two_id', 'last_message_at']);
            $table->dropIndex(['order_id', 'channel_type']);
            $table->dropColumn([
                'channel_type',
                'participant_one_id',
                'participant_two_id',
                'order_id',
                'is_archived',
                'archived_at',
            ]);
        });
    }
};
