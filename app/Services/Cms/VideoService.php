<?php

namespace App\Services\Cms;

use App\Models\User;
use App\Models\Video;

/**
 * Shared business logic for YouTube activity videos.
 */
class VideoService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createVideo(array $data): Video
    {
        return Video::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateVideo(Video $video, array $data): Video
    {
        $video->update($data);

        return $video->fresh() ?? $video;
    }

    public function deleteVideo(User $actor, Video $video): void
    {
        if (! $actor->hasRole('superadmin') && $video->is_visible) {
            abort(403, 'Editor hanya dapat menghapus video yang disembunyikan terlebih dahulu.');
        }

        $video->delete();
    }
}
