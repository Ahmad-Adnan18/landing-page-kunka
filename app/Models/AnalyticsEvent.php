<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Lightweight internal analytics event record.
 */
class AnalyticsEvent extends Model
{
    public $timestamps = false;

    public const ALLOWED_EVENTS = [
        'wa_click_psb',
        'wa_click_donasi',
        'donation_web_click',
        'brochure_download',
        'video_play',
        'post_share_wa',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'event_name',
        'target_type',
        'target_id',
        'page_path',
        'referrer',
        'session_hash',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
