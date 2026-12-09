<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\Cms\DocxImportService;
use App\Services\Cms\PostService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    public function importDocx(Request $request, DocxImportService $docxService): RedirectResponse
    {
        $validated = $request->validate(
            [
                'files' => ['required', 'array', 'min:1', 'max:20'],
                'files.*' => ['required', 'file', 'max:10240'],
                'category' => ['required', Rule::in(array_keys(Post::CATEGORIES))],
                'skip_duplicates' => ['nullable', 'boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        /** @var list<UploadedFile> $uploadedFiles */
        $uploadedFiles = $request->file('files', []);
        foreach ($uploadedFiles as $file) {
            if (strtolower($file->getClientOriginalExtension()) !== 'docx') {
                return back()->withErrors([
                    'files' => 'Semua file harus berformat .docx (file bermasalah: '.$file->getClientOriginalName().').',
                ]);
            }
        }

        $category = (string) $validated['category'];
        $skipDuplicates = array_key_exists('skip_duplicates', $validated) ? (bool) $validated['skip_duplicates'] : true;

        $allStoredPaths = [];
        $parsedDocs = [];

        try {
            foreach ($uploadedFiles as $file) {
                $parsed = $docxService->parseUploadedDocx($file);
                $allStoredPaths = [...$allStoredPaths, ...$parsed['stored_paths']];
                $parsedDocs[] = $parsed;
            }
        } catch (\Throwable $exception) {
            $docxService->cleanupStoredPaths($allStoredPaths);

            return back()->withErrors([
                'files' => $exception->getMessage() ?: 'Gagal membaca salah satu file .docx.',
            ]);
        }

        $createdCount = 0;
        $skippedCount = 0;

        try {
            DB::transaction(function () use ($request, $parsedDocs, $docxService, $category, $skipDuplicates, &$createdCount, &$skippedCount): void {
                foreach ($parsedDocs as $doc) {
                    $title = $doc['title'];
                    $baseSlug = Str::slug($title) ?: 'berita';

                    if ($skipDuplicates) {
                        $exists = Post::query()
                            ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($title)])
                            ->orWhere('slug', $baseSlug)
                            ->exists();

                        if ($exists) {
                            $docxService->cleanupStoredPaths($doc['stored_paths']);
                            $skippedCount++;

                            continue;
                        }
                    }

                    $this->postService->createPost($request->user(), [
                        'title' => $title,
                        'excerpt' => $doc['excerpt'],
                        'body' => $doc['body_html'],
                        'cover' => $doc['cover_url'],
                        'category' => $category,
                        'is_featured' => false,
                        'status' => Post::STATUS_DRAFT,
                    ]);

                    $createdCount++;
                }
            });
        } catch (\Throwable $exception) {
            $docxService->cleanupStoredPaths($allStoredPaths);

            return back()->withErrors([
                'files' => $exception->getMessage() ?: 'Gagal menyimpan draf hasil impor .docx.',
            ]);
        }

        if ($createdCount === 0 && $skippedCount > 0) {
            return back()->with('warning', "Semua {$skippedCount} file .docx dilewati karena judul atau slug berita sudah ada.");
        }

        $message = "{$createdCount} draf berita berhasil diimpor dari .docx.";
        if ($skippedCount > 0) {
            $message .= " ({$skippedCount} file dilewati karena duplikat.)";
        }

        return redirect()
            ->route('admin.posts.index', ['status' => Post::STATUS_DRAFT])
            ->with('success', $message);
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
