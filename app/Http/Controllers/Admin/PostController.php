<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\HtmlSanitizerService;
use App\Services\ImageService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages news posts, HTML sanitization, featured post limit confirmation, and editor draft-only deletion.
 */
class PostController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->string('status')->toString();
        $category = $request->string('category')->toString();
        $search = $request->string('search')->toString();

        $posts = Post::query()
            ->with('author:id,name')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/posts/Index', [
            'posts' => $posts,
            'categories' => Post::CATEGORIES,
            'featuredCount' => Post::query()->featured()->count(),
            'canDeletePublished' => $request->user()->hasRole('superadmin'),
            'filters' => [
                'status' => $status,
                'category' => $category,
                'search' => $search,
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/posts/Form', [
            'post' => null,
            'categories' => Post::CATEGORIES,
            'featuredPosts' => $this->currentFeaturedPosts(),
        ]);
    }

    public function store(Request $request, ImageService $images, HtmlSanitizerService $sanitizer): RedirectResponse
    {
        $validated = $this->validatePost($request);

        DB::transaction(function () use ($request, $validated, $images, $sanitizer) {
            $this->handleFeaturedLimit($request, $validated['is_featured']);

            $coverPath = $request->hasFile('cover')
                ? Storage::url($images->storeAsWebp($request->file('cover'), 'posts', maxWidth: 1600))
                : null;

            $status = $validated['status'];
            $publishedAt = $status === Post::STATUS_PUBLISHED
                ? ($validated['published_at'] ?? now())
                : ($validated['published_at'] ?? null);

            Post::query()->create([
                'user_id' => $request->user()->id,
                'title' => $validated['title'],
                'slug' => $this->makeUniqueSlug(($validated['slug'] ?? '') ?: $validated['title']),
                'excerpt' => $validated['excerpt'] ?? null,
                'body' => $sanitizer->clean($validated['body']),
                'cover' => $coverPath,
                'category' => $validated['category'],
                'is_featured' => (bool) $validated['is_featured'],
                'status' => $status,
                'published_at' => $publishedAt,
            ]);
        });

        return redirect()->route('admin.posts.index')->with('success', 'Berita berhasil disimpan.');
    }

    public function edit(Post $post): Response
    {
        return Inertia::render('admin/posts/Form', [
            'post' => $post,
            'categories' => Post::CATEGORIES,
            'featuredPosts' => $this->currentFeaturedPosts($post->id),
        ]);
    }

    public function update(Request $request, Post $post, ImageService $images, HtmlSanitizerService $sanitizer): RedirectResponse
    {
        $validated = $this->validatePost($request, $post->id);

        DB::transaction(function () use ($request, $post, $validated, $images, $sanitizer) {
            $this->handleFeaturedLimit($request, $validated['is_featured'], $post);

            $coverPath = $post->cover;
            if ($request->boolean('remove_cover') && $coverPath) {
                $images->delete($this->toRelativeStoragePath($coverPath));
                $coverPath = null;
            }
            if ($request->hasFile('cover')) {
                if ($coverPath) {
                    $images->delete($this->toRelativeStoragePath($coverPath));
                }
                $coverPath = Storage::url($images->storeAsWebp($request->file('cover'), 'posts', maxWidth: 1600));
            }

            $status = $validated['status'];
            $publishedAt = $status === Post::STATUS_PUBLISHED
                ? ($validated['published_at'] ?? $post->published_at ?? now())
                : ($validated['published_at'] ?? $post->published_at);

            $post->update([
                'title' => $validated['title'],
                'slug' => $this->makeUniqueSlug(($validated['slug'] ?? '') ?: $validated['title'], $post->id),
                'excerpt' => $validated['excerpt'] ?? null,
                'body' => $sanitizer->clean($validated['body']),
                'cover' => $coverPath,
                'category' => $validated['category'],
                'is_featured' => (bool) $validated['is_featured'],
                'status' => $status,
                'published_at' => $publishedAt,
            ]);
        });

        return redirect()->route('admin.posts.index')->with('success', 'Berita berhasil diperbarui.');
    }

    public function destroy(Request $request, Post $post, ImageService $images): RedirectResponse
    {
        if (! $request->user()->hasRole('superadmin') && $post->status !== Post::STATUS_DRAFT) {
            abort(403, 'Editor hanya dapat menghapus berita berstatus draf.');
        }

        if ($post->cover) {
            $images->delete($this->toRelativeStoragePath($post->cover));
        }

        $post->delete();

        return back()->with('success', 'Berita berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePost(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate(
            [
                'title' => ['required', 'string', 'max:150'],
                'slug' => ['nullable', 'string', 'max:170', Rule::unique('posts', 'slug')->ignore($ignoreId)],
                'excerpt' => ['nullable', 'string', 'max:400'],
                'body' => ['required', 'string'],
                'cover' => ValidationRules::imageUpload(),
                'remove_cover' => ['boolean'],
                'category' => ['required', Rule::in(array_keys(Post::CATEGORIES))],
                'is_featured' => ['required', 'boolean'],
                'replace_featured_id' => ['nullable', 'integer', 'exists:posts,id'],
                'status' => ['required', Rule::in([Post::STATUS_DRAFT, Post::STATUS_PUBLISHED])],
                'published_at' => ['nullable', 'date'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );
    }

    /**
     * Enforce max 3 featured posts unless admin explicitly confirms which featured post to replace.
     */
    private function handleFeaturedLimit(Request $request, bool $isFeatured, ?Post $currentPost = null): void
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

        $replaceId = $request->integer('replace_featured_id');
        if ($replaceId > 0 && $otherFeatured->contains('id', $replaceId)) {
            Post::query()->where('id', $replaceId)->update(['is_featured' => false]);

            return;
        }

        throw ValidationException::withMessages([
            'is_featured' => 'Maksimal 3 berita unggulan sekaligus. Pilih berita unggulan yang ingin diganti untuk melanjutkan.',
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, array{id: int, title: string, published_at: string|null}>
     */
    private function currentFeaturedPosts(?int $excludeId = null)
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

    private function makeUniqueSlug(string $source, ?int $ignoreId = null): string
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

    private function toRelativeStoragePath(string $urlOrPath): string
    {
        return str_starts_with($urlOrPath, '/storage/')
            ? substr($urlOrPath, strlen('/storage/'))
            : ltrim($urlOrPath, '/');
    }
}
