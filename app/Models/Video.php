<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * YouTube activity video shown on the landing page.
 */
class Video extends Model
{
    use LogsActivity;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'youtube_url',
        'sort_order',
        'is_visible',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    /**
     * Configure activity logging for videos.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['title', 'youtube_url', 'sort_order', 'is_visible'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('video');
    }

    /**
     * Scope visible videos in display order.
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true)->orderBy('sort_order');
    }

    /**
     * Extract the YouTube video ID from standard youtube.com or youtu.be URLs.
     */
    public function youtubeId(): ?string
    {
        $pattern = '/(?:(?:www\.|m\.)?youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i';

        if (preg_match($pattern, $this->youtube_url, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Get the automatic YouTube thumbnail URL for facade rendering.
     */
    public function thumbnailUrl(): ?string
    {
        $id = $this->youtubeId();

        return $id ? "https://i.ytimg.com/vi/{$id}/hqdefault.jpg" : null;
    }
}
