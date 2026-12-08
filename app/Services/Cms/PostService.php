<?php

namespace App\Services\Cms;

use App\Models\Post;
use App\Models\User;
use App\Services\HtmlSanitizerService;
use App\Services\ImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Shared business logic for news posts, slug generation, sanitization, and featured limits.
 */
class PostService
{
    public function __construct(
        private readonly ImageService $images,
        private readonly HtmlSanitizerService $sanitizer,
    ) {}

    /**
     * Create a news post inside a DB transaction enforcing featured limit and HTML sanitization.
     *
     * @param  array<string, mixed>  $validated
     */
    public function createPost(
        User $author,
        array $validated,
        ?UploadedFile $cover = null,
        ?int $replaceFeaturedId = null,
    ): Post {
        return DB::transaction(function () use ($author, $validated, $cover, $replaceFeaturedId) {
            $isFeatured = (bool) ($validated['is_featured'] ?? false);
            $this->enforceFeaturedLimit($isFeatured, $replaceFeaturedId);

            $coverPath = $validated['cover'] ?? null;
            if ($cover) {
                $coverPath = Storage::url($this->images->storeAsWebp($cover, 'posts', maxWidth: 1600));
            }

            $status = (string) ($validated['status'] ?? Post::STATUS_DRAFT);
            $publishedAt = $status === Post::STATUS_PUBLISHED
                ? ($validated['published_at'] ?? now())
                : ($validated['published_at'] ?? null);

            return Post::query()->create([
                'user_id' => $author->id,
                'title' => trim((string) $validated['title']),
                'slug' => $this->makeUniqueSlug((string) (($validated['slug'] ?? '') ?: $validated['title'])),
                'excerpt' => isset($validated['excerpt']) ? trim((string) $validated['excerpt']) : null,
                'body' => $this->sanitizer->clean((string) $validated['body']),
                'cover' => $coverPath ?: null,
                'category' => (string) $validated['category'],
                'is_featured' => $isFeatured,
                'status' => $status,
                'published_at' => $publishedAt,
            ]);
        });
    }

    /**
     * Update an existing news post cleanly with optional cover replacement/removal.
     *
     * @param  array<string, mixed>  $validated
     */
    public function updatePost(
        Post $post,
        array $validated,
        ?UploadedFile $cover = null,
        bool $removeCover = false,
        ?int $replaceFeaturedId = null,
    ): Post {
        return DB::transaction(function () use ($post, $validated, $cover, $removeCover, $replaceFeaturedId) {
            $isFeatured = (bool) ($validated['is_featured'] ?? false);
            $this->enforceFeaturedLimit($isFeatured, $replaceFeaturedId, $post);

            $coverPath = $post->cover;
            if ($removeCover && $coverPath) {
                $this->images->deleteByUrl($coverPath);
                $coverPath = null;
            }
            if ($cover) {
                $this->images->deleteByUrl($coverPath);
                $coverPath = Storage::url($this->images->storeAsWebp($cover, 'posts', maxWidth: 1600));
            } elseif (array_key_exists('cover', $validated) && is_string($validated['cover']) && $validated['cover'] !== '') {
                $coverPath = $validated['cover'];
            }

            $status = (string) $validated['status'];
            $publishedAt = $status === Post::STATUS_PUBLISHED
                ? ($validated['published_at'] ?? $post->published_at ?? now())
                : ($validated['published_at'] ?? $post->published_at);

            $post->update([
                'title' => trim((string) $validated['title']),
                'slug' => $this->makeUniqueSlug((string) (($validated['slug'] ?? '') ?: $validated['title']), $post->id),
                'excerpt' => isset($validated['excerpt']) ? trim((string) $validated['excerpt']) : null,
                'body' => $this->sanitizer->clean((string) $validated['body']),
                'cover' => $coverPath,
                'category' => (string) $validated['category'],
                'is_featured' => $isFeatured,
                'status' => $status,
                'published_at' => $publishedAt,
            ]);

            return $post->fresh() ?? $post;
        });
    }

    /**
     * Enforce editor draft-only delete rule and remove orphaned cover images.
     */
    public function deletePost(User $actor, Post $post): void
    {
        if (! $actor->hasRole('superadmin') && $post->status !== Post::STATUS_DRAFT) {
            abort(403, 'Editor hanya dapat menghapus berita berstatus draf.');
        }

        $this->images->deleteByUrl($post->cover);
        $post->delete();
    }

    /**
     * Enforce max 3 featured posts unless admin explicitly chooses which featured post to replace.
     */
    public function enforceFeaturedLimit(bool $isFeatured, ?int $replaceFeaturedId = null, ?Post $currentPost = null): void
    {
        if (! $isFeatured) {
            return;
        }

        $otherFeatured = Post::query()
            ->featured()
            ->when($currentPost, fn ($q) => $q->where('id', '!=', $currentPost->id))
            ->get(['id', 'title']);

        if ($otherFeatured->count() < Post::MAX_FEATURED) {
            return;
        }

        if ($replaceFeaturedId && $replaceFeaturedId > 0 && $otherFeatured->contains('id', $replaceFeaturedId)) {
            Post::query()->where('id', $replaceFeaturedId)->update(['is_featured' => false]);

            return;
        }

        throw ValidationException::withMessages([
            'is_featured' => 'Maksimal 3 berita unggulan sekaligus. Pilih berita unggulan yang ingin diganti untuk melanjutkan.',
        ]);
    }

    /**
     * Generate a guaranteed-unique slug for a news post.
     */
    public function makeUniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'berita';
        $slug = $base;
        $counter = 2;

        while (
            Post::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /**
     * @return Collection<int, array{id: int, title: string, published_at: string|null}>
     */
    public function currentFeaturedPosts(?int $excludeId = null)
    {
        return Post::query()
            ->featured()
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->orderByDesc('published_at')
            ->get(['id', 'title', 'published_at'])
            ->map(fn (Post $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'published_at' => $item->published_at?->format('d M Y'),
            ]);
    }
}
