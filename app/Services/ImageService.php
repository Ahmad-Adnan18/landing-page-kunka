<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Handles uploaded image compression and conversion to WebP on the public disk.
 */
class ImageService
{
    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = ImageManager::usingDriver(Driver::class);
    }

    /**
     * Compress an uploaded image, resize down if wider than $maxWidth, and store as WebP.
     */
    public function storeAsWebp(
        UploadedFile $file,
        string $directory = 'uploads',
        int $maxWidth = 1600,
        int $quality = 82,
    ): string {
        $this->ensureSufficientMemory();

        $image = $this->manager
            ->decodePath($file->getRealPath())
            ->orient()
            ->scaleDown(width: $maxWidth);

        $encoded = $image->encodeUsingFormat(Format::WEBP, quality: $quality);

        $filename = trim($directory, '/').'/'.Str::uuid().'.webp';
        Storage::disk('public')->put($filename, $encoded->toString());

        return $filename;
    }

    /**
     * Validate raw binary image bytes, re-encode pixels as sanitized WebP, and store on the public disk.
     */
    public function storeBinaryAsWebp(
        string $binary,
        string $directory = 'news-inline',
        int $maxWidth = 1400,
        int $quality = 82,
    ): ?string {
        if ($binary === '' || strlen($binary) > 12 * 1024 * 1024) {
            return null;
        }

        $info = @getimagesizefromstring($binary);
        if (! is_array($info) || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
            return null;
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (! in_array((string) ($info['mime'] ?? ''), $allowedMimes, true)) {
            return null;
        }

        try {
            $this->ensureSufficientMemory();

            $image = $this->manager
                ->decodeBinary($binary)
                ->orient()
                ->scaleDown(width: $maxWidth);

            $encoded = $image->encodeUsingFormat(Format::WEBP, quality: $quality);

            $filename = trim($directory, '/').'/'.Str::uuid().'.webp';
            Storage::disk('public')->put($filename, $encoded->toString());

            return $filename;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Store uploaded image scaled down to $maxWidth while keeping PNG transparency intact.
     */
    public function storeOptimizedImage(
        UploadedFile $file,
        string $directory = 'uploads',
        int $maxWidth = 1600,
        int $quality = 82,
    ): string {
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());
        $isPng = $extension === 'png' || $file->getMimeType() === 'image/png';

        if (! $isPng) {
            return $this->storeAsWebp($file, $directory, $maxWidth, $quality);
        }

        $this->ensureSufficientMemory();

        $image = $this->manager
            ->decodePath($file->getRealPath())
            ->orient()
            ->scaleDown(width: $maxWidth);

        $encoded = $image->encodeUsingFormat(Format::PNG);

        $filename = trim($directory, '/').'/'.Str::uuid().'.png';
        Storage::disk('public')->put($filename, $encoded->toString());

        return $filename;
    }

    /**
     * Raise PHP memory limit temporarily so large high-res PNG/JPG uploads do not OOM GD.
     */
    private function ensureSufficientMemory(): void
    {
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }
    }

    /**
     * Delete a stored file on the public disk if it exists.
     */
    public function delete(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Delete a stored file given either a /storage/... URL or a relative disk path.
     */
    public function deleteByUrl(?string $urlOrPath): void
    {
        $relative = $this->toRelativeStoragePath($urlOrPath);
        if ($relative !== '') {
            $this->delete($relative);
        }
    }

    /**
     * Convert a /storage/... URL or relative path into a public-disk relative path.
     */
    public function toRelativeStoragePath(?string $urlOrPath): string
    {
        $trimmed = trim((string) $urlOrPath);
        if ($trimmed === '') {
            return '';
        }

        return str_starts_with($trimmed, '/storage/')
            ? substr($trimmed, strlen('/storage/'))
            : ltrim($trimmed, '/');
    }
}
