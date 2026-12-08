<?php

namespace App\Services\Cms;

use Illuminate\Support\Facades\Storage;

/**
 * Lists uploaded public-disk image assets so the AI assistant selects real paths without guessing.
 */
class MediaLibraryService
{
    public const IMAGE_DIRECTORIES = ['uploads', 'posts', 'hero-slides', 'pages', 'psb-banners', 'donations', 'news-inline', 'caretakers'];

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    /**
     * Return recent image URLs stored on the public disk.
     *
     * @return list<array{path: string, url: string, folder: string, modified_at: string}>
     */
    public function listImages(int $limit = 40): array
    {
        $disk = Storage::disk('public');
        $items = [];

        foreach (self::IMAGE_DIRECTORIES as $folder) {
            if (! $disk->exists($folder)) {
                continue;
            }

            foreach ($disk->files($folder) as $path) {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                if (! in_array($ext, self::IMAGE_EXTENSIONS, true)) {
                    continue;
                }

                $timestamp = $disk->lastModified($path);
                $items[] = [
                    'path' => $path,
                    'url' => Storage::url($path),
                    'folder' => $folder,
                    'timestamp' => $timestamp,
                    'modified_at' => date('Y-m-d H:i', $timestamp),
                ];
            }
        }

        usort($items, fn (array $a, array $b) => $b['timestamp'] <=> $a['timestamp']);

        return array_map(
            fn (array $item) => [
                'path' => $item['path'],
                'url' => $item['url'],
                'folder' => $item['folder'],
                'modified_at' => $item['modified_at'],
            ],
            array_slice($items, 0, max(1, min($limit, 100))),
        );
    }
}
