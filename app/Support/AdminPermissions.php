<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;

/**
 * Defines granular admin module permissions assignable to editor accounts.
 */
class AdminPermissions
{
    public const MANAGE_PAGES = 'manage_pages';

    public const MANAGE_PROGRAMS = 'manage_programs';

    public const MANAGE_PSB = 'manage_psb';

    public const MANAGE_DONATIONS = 'manage_donations';

    public const MANAGE_POSTS = 'manage_posts';

    public const MANAGE_VIDEOS = 'manage_videos';

    public const USE_AI_ASSISTANT = 'use_ai_assistant';

    /**
     * Map of permission key => Indonesian menu label.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::MANAGE_PAGES => 'Halaman (Hero & Profil)',
            self::MANAGE_PROGRAMS => 'Program & Jadwal',
            self::MANAGE_PSB => 'PSB & FAQ',
            self::MANAGE_DONATIONS => 'Donasi',
            self::MANAGE_POSTS => 'Berita & Pengumuman',
            self::MANAGE_VIDEOS => 'Video Kegiatan',
            self::USE_AI_ASSISTANT => 'Asisten Konten AI',
        ];
    }

    /**
     * All assignable editor module permission keys.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::labels());
    }

    /**
     * Ensure all defined permissions exist in the database.
     */
    public static function ensureExist(): void
    {
        foreach (self::keys() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }
}
