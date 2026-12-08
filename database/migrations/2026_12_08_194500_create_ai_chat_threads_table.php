<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_chat_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'last_message_at']);
        });

        Schema::table('ai_chat_messages', function (Blueprint $table) {
            $table->foreignId('thread_id')->nullable()->after('user_id')->constrained('ai_chat_threads')->cascadeOnDelete();
            $table->index(['thread_id', 'id']);
        });

        $userIds = DB::table('ai_chat_messages')
            ->whereNull('thread_id')
            ->distinct()
            ->pluck('user_id');

        foreach ($userIds as $userId) {
            $firstUserPrompt = DB::table('ai_chat_messages')
                ->where('user_id', $userId)
                ->where('role', 'user')
                ->orderBy('id')
                ->value('content');

            $title = $firstUserPrompt
                ? mb_substr(preg_replace('/\s+/', ' ', trim((string) $firstUserPrompt)) ?: 'Percakapan Sebelumnya', 0, 60)
                : 'Percakapan Sebelumnya';

            $now = now();
            $threadId = DB::table('ai_chat_threads')->insertGetId([
                'user_id' => $userId,
                'title' => $title,
                'last_message_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('ai_chat_messages')
                ->where('user_id', $userId)
                ->whereNull('thread_id')
                ->update(['thread_id' => $threadId]);
        }
    }

    public function down(): void
    {
        Schema::table('ai_chat_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('thread_id');
        });

        Schema::dropIfExists('ai_chat_threads');
    }
};
