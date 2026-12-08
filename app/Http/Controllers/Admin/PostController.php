<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\Cms\PostService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages news posts via shared PostService business rules.
 */
class PostController extends Controller
{
    public function __construct(private readonly PostService $postService) {}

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
            'featuredPosts' => $this->postService->currentFeaturedPosts(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePost($request);

        $this->postService->createPost(
            $request->user(),
            $validated,
            $request->file('cover'),
            $request->integer('replace_featured_id') ?: null,
        );

        return redirect()->route('admin.posts.index')->with('success', 'Berita berhasil disimpan.');
    }

    public function edit(Post $post): Response
    {
        return Inertia::render('admin/posts/Form', [
            'post' => $post,
            'categories' => Post::CATEGORIES,
            'featuredPosts' => $this->postService->currentFeaturedPosts($post->id),
        ]);
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        $validated = $this->validatePost($request, $post->id);

        $this->postService->updatePost(
            $post,
            $validated,
            $request->file('cover'),
            $request->boolean('remove_cover'),
            $request->integer('replace_featured_id') ?: null,
        );

        return redirect()->route('admin.posts.index')->with('success', 'Berita berhasil diperbarui.');
    }

    public function destroy(Request $request, Post $post): RedirectResponse
    {
        $this->postService->deletePost($request->user(), $post);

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
}
