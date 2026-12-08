<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores per-admin conversation messages and preview proposal cards for Asisten Konten AI.
 */
class AiChatMessage extends Model
{
    protected $fillable = [
        'user_id',
        'thread_id',
        'role',
        'content',
        'attached_media_url',
        'proposals',
    ];

    protected function casts(): array
    {
        return [
            'proposals' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(AiChatThread::class, 'thread_id');
    }
}
