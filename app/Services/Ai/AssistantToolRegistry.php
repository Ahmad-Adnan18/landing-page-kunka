<?php

namespace App\Services\Ai;

use App\Models\DailySchedule;
use App\Models\Faq;
use App\Models\Page;
use App\Models\Post;
use App\Models\Program;
use App\Models\PsbPeriod;
use App\Models\User;
use App\Models\Video;
use App\Services\Cms\MediaLibraryService;
use App\Services\Cms\PageContentService;
use App\Services\Cms\PostService;
use App\Services\Cms\ProgramScheduleService;
use App\Services\Cms\PsbService;
use App\Services\Cms\VideoService;
use App\Services\HtmlSanitizerService;
use App\Services\PublicSiteService;
use App\Support\AdminPermissions;
use App\Support\ValidationRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Defines permission-filtered AI tools. Read tools execute immediately; write tools only emit confirmation proposals.
 */
class AssistantToolRegistry
{
    public function __construct(
        private readonly PageContentService $pageService,
        private readonly PostService $postService,
        private readonly ProgramScheduleService $programService,
        private readonly PsbService $psbService,
        private readonly VideoService $videoService,
        private readonly MediaLibraryService $mediaService,
        private readonly PublicSiteService $publicSite,
        private readonly HtmlSanitizerService $sanitizer,
    ) {}

    /**
     * Map tool name => required permission (array of any allowed permissions, or null if role check handled inside).
     *
     * @return array<string, list<string>>
     */
    public function permissionMap(): array
    {
        return [
            'get_hero_and_portal' => [AdminPermissions::MANAGE_PAGES],
            'list_media' => [AdminPermissions::MANAGE_PAGES, AdminPermissions::MANAGE_POSTS],
            'list_posts' => [AdminPermissions::MANAGE_POSTS],
            'list_videos' => [AdminPermissions::MANAGE_VIDEOS],
            'list_programs_and_schedules' => [AdminPermissions::MANAGE_PROGRAMS],
            'list_psb_and_faqs' => [AdminPermissions::MANAGE_PSB],
            'propose_create_post_draft' => [AdminPermissions::MANAGE_POSTS],
            'propose_batch_post_drafts' => [AdminPermissions::MANAGE_POSTS],
            'propose_update_post_draft' => [AdminPermissions::MANAGE_POSTS],
            'propose_upsert_video' => [AdminPermissions::MANAGE_VIDEOS],
            'propose_upsert_program' => [AdminPermissions::MANAGE_PROGRAMS],
            'propose_upsert_schedule' => [AdminPermissions::MANAGE_PROGRAMS],
            'propose_upsert_faq' => [AdminPermissions::MANAGE_PSB],
            'propose_update_hero_text' => [AdminPermissions::MANAGE_PAGES],
            'propose_update_portal_slides' => [AdminPermissions::MANAGE_PAGES],
            'propose_update_profile_text' => [AdminPermissions::MANAGE_PAGES],
        ];
    }

    public function canUseTool(User $user, string $toolName): bool
    {
        $map = $this->permissionMap();
        if (! array_key_exists($toolName, $map)) {
            return false;
        }

        if ($user->hasRole('superadmin')) {
            return true;
        }

        foreach ($map[$toolName] as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return OpenAI-format tool declarations allowed for this user.
     *
     * @return list<array<string, mixed>>
     */
    public function declarationsFor(User $user): array
    {
        return array_values(array_filter(
            $this->allDeclarations(),
            fn (array $tool) => $this->canUseTool($user, (string) ($tool['function']['name'] ?? '')),
        ));
    }

    /**
     * Execute a read tool immediately, or validate and build a pending proposal for a write tool.
     *
     * @param  array<string, mixed>  $args
     * @return array{kind: 'read'|'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    public function handleToolCall(User $user, string $toolName, array $args): array
    {
        if (! $this->canUseTool($user, $toolName)) {
            return [
                'kind' => 'error',
                'output' => ['error' => 'Akun Anda tidak memiliki izin untuk aksi ini.'],
            ];
        }

        return match ($toolName) {
            'get_hero_and_portal' => ['kind' => 'read', 'output' => $this->readHeroAndPortal()],
            'list_media' => ['kind' => 'read', 'output' => ['images' => $this->mediaService->listImages(40)]],
            'list_posts' => ['kind' => 'read', 'output' => $this->readPosts($args)],
            'list_videos' => ['kind' => 'read', 'output' => $this->readVideos()],
            'list_programs_and_schedules' => ['kind' => 'read', 'output' => $this->readProgramsAndSchedules()],
            'list_psb_and_faqs' => ['kind' => 'read', 'output' => $this->readPsbAndFaqs()],
            'propose_create_post_draft' => $this->buildCreatePostProposal($args),
            'propose_batch_post_drafts' => $this->buildBatchCreatePostsProposal($args),
            'propose_update_post_draft' => $this->buildUpdatePostProposal($args),
            'propose_upsert_video' => $this->buildUpsertVideoProposal($args),
            'propose_upsert_program' => $this->buildUpsertProgramProposal($args),
            'propose_upsert_schedule' => $this->buildUpsertScheduleProposal($args),
            'propose_upsert_faq' => $this->buildUpsertFaqProposal($args),
            'propose_update_hero_text' => $this->buildUpdateHeroTextProposal($args),
            'propose_update_portal_slides' => $this->buildUpdatePortalSlidesProposal($args),
            'propose_update_profile_text' => $this->buildUpdateProfileTextProposal($args),
            default => ['kind' => 'error', 'output' => ['error' => 'Tool tidak dikenal.']],
        };
    }

    /**
     * Commit a validated pending proposal using the shared CMS Service Layer.
     *
     * @param  array<string, mixed>  $proposal
     * @return array{message: string, redirect_url: string}
     */
    public function commitProposal(User $user, array $proposal): array
    {
        $tool = (string) ($proposal['tool'] ?? '');
        if (! $this->canUseTool($user, $tool)) {
            abort(403, 'Izin Anda sudah berubah dan tidak mencukupi untuk menerapkan perubahan ini.');
        }

        $payload = is_array($proposal['payload'] ?? null) ? $proposal['payload'] : [];

        return match ($tool) {
            'propose_create_post_draft' => $this->commitCreatePost($user, $payload),
            'propose_batch_post_drafts' => $this->commitBatchCreatePosts($user, $payload),
            'propose_update_post_draft' => $this->commitUpdatePost($payload),
            'propose_upsert_video' => $this->commitUpsertVideo($payload),
            'propose_upsert_program' => $this->commitUpsertProgram($payload),
            'propose_upsert_schedule' => $this->commitUpsertSchedule($payload),
            'propose_upsert_faq' => $this->commitUpsertFaq($payload),
            'propose_update_hero_text' => $this->commitUpdateHeroText($payload),
            'propose_update_portal_slides' => $this->commitUpdatePortalSlides($payload),
            'propose_update_profile_text' => $this->commitUpdateProfileText($payload),
            default => abort(422, 'Jenis usulan aksi tidak valid.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function readHeroAndPortal(): array
    {
        $hero = Page::query()->where('key', 'hero')->first();
        $portal = Page::query()->where('key', 'portal')->first();
        $profil = Page::query()->where('key', 'profil')->first();
        $psb = $this->publicSite->activePsbPeriod();
        $levels = Program::query()->active()->take(4)->pluck('level')->filter()->values()->all();

        return [
            'hero' => [
                'title' => $hero?->title ?? 'Pondok Pesantren Kun Karima',
                'arabic_title' => $hero?->content['arabic_title'] ?? '',
                'subtitle' => $hero?->content['subtitle'] ?? '',
                'cta_label' => $hero?->content['cta_label'] ?? 'Daftar Santri Baru',
                'highlights' => $hero?->content['highlights'] ?? [],
                'slides_count' => count($hero?->content['slides'] ?? []),
            ],
            'portal_slides' => $this->publicSite->portalSlides($portal, $psb, $levels),
            'profil' => [
                'title' => $profil?->title ?? 'Profil Pondok Pesantren Kun Karima',
                'history' => $profil?->content['history'] ?? '',
                'vision' => $profil?->content['vision'] ?? '',
                'missions' => $profil?->content['missions'] ?? [],
                'legality' => $profil?->content['legality'] ?? '',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function readPosts(array $args): array
    {
        $postId = isset($args['post_id']) && (int) $args['post_id'] > 0 ? (int) $args['post_id'] : null;
        $includeBody = (bool) ($args['include_body'] ?? ($postId !== null));
        $status = in_array($args['status'] ?? '', [Post::STATUS_DRAFT, Post::STATUS_PUBLISHED], true)
            ? (string) $args['status']
            : null;
        $search = trim((string) ($args['search'] ?? ''));

        $limit = $postId !== null ? 1 : ($includeBody ? 5 : 20);
        $columns = ['id', 'title', 'slug', 'category', 'status', 'is_featured', 'excerpt', 'cover', 'published_at'];
        if ($includeBody) {
            $columns[] = 'body';
        }

        $posts = Post::query()
            ->when($postId !== null, fn ($q) => $q->where('id', $postId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->latest('id')
            ->take($limit)
            ->get($columns)
            ->map(function (Post $post) use ($includeBody): array {
                $row = [
                    'id' => $post->id,
                    'title' => $post->title,
                    'slug' => $post->slug,
                    'category' => $post->category,
                    'status' => $post->status,
                    'is_featured' => $post->is_featured,
                    'excerpt' => $post->excerpt,
                    'cover' => $post->cover,
                    'published_at' => $post->published_at?->format('Y-m-d'),
                ];

                if ($includeBody) {
                    $row['body_html'] = $post->body;
                }

                return $row;
            })
            ->all();

        return ['posts' => $posts, 'categories' => Post::CATEGORIES];
    }

    /**
     * @return array<string, mixed>
     */
    private function readVideos(): array
    {
        $videos = Video::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'title', 'youtube_url', 'sort_order', 'is_visible'])
            ->toArray();

        return ['videos' => $videos];
    }

    /**
     * @return array<string, mixed>
     */
    private function readProgramsAndSchedules(): array
    {
        return [
            'programs' => Program::query()
                ->orderBy('sort_order')
                ->get(['id', 'name', 'level', 'description', 'daily_activities', 'is_active', 'sort_order'])
                ->toArray(),
            'schedules' => DailySchedule::query()
                ->with('program:id,name,level')
                ->orderBy('program_id')
                ->orderBy('sort_order')
                ->get(['id', 'program_id', 'time_range', 'activity', 'description', 'sort_order'])
                ->toArray(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readPsbAndFaqs(): array
    {
        return [
            'active_period' => PsbPeriod::query()
                ->active()
                ->first(['id', 'year', 'is_open', 'show_banner', 'schedule', 'requirements', 'fees', 'flow'])?->toArray(),
            'faqs' => Faq::query()
                ->ordered()
                ->orderBy('id')
                ->get(['id', 'question', 'answer', 'sort_order'])
                ->toArray(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildCreatePostProposal(array $args): array
    {
        $validator = Validator::make(
            $args,
            [
                'title' => ['required', 'string', 'max:150'],
                'category' => ['required', Rule::in(array_keys(Post::CATEGORIES))],
                'excerpt' => ['nullable', 'string', 'max:400'],
                'body_html' => ['required', 'string', 'max:30000'],
                'cover_url' => ['nullable', 'string', 'max:500'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $cleanBody = $this->sanitizer->clean($this->ensureHtmlParagraphs((string) $data['body_html']));
        $cover = $this->resolveExistingStorageUrl($data['cover_url'] ?? null);
        if (($data['cover_url'] ?? '') !== '' && $cover === null) {
            return ['kind' => 'error', 'output' => ['error' => 'Path gambar sampul tidak ditemukan di galeri server. Panggil list_media terlebih dahulu.']];
        }

        $payload = [
            'title' => trim((string) $data['title']),
            'category' => (string) $data['category'],
            'excerpt' => trim((string) ($data['excerpt'] ?? '')) ?: Str::limit(trim(strip_tags($cleanBody)), 180),
            'body' => $cleanBody,
            'cover' => $cover,
            'is_featured' => false,
            'status' => Post::STATUS_DRAFT,
        ];

        return $this->makeProposal(
            tool: 'propose_create_post_draft',
            permission: AdminPermissions::MANAGE_POSTS,
            module: 'Berita & Pengumuman',
            actionLabel: 'Buat Draf Berita Baru',
            summary: "Membuat draf berita \"{$payload['title']}\" pada kategori ".Post::CATEGORIES[$payload['category']].'.',
            before: ['Status' => 'Artikel baru (belum ada di database)'],
            after: [
                'Judul' => $payload['title'],
                'Kategori' => Post::CATEGORIES[$payload['category']],
                'Ringkasan' => $payload['excerpt'],
                'Status' => 'Draf (aman, belum tayang ke publik)',
                'Gambar Sampul' => $cover ?: '(Belum ada, bisa ditambahkan di editor)',
            ],
            warnings: ['Berita akan disimpan sebagai Draf. Anda bisa meninjau dan menekan Terbitkan di editor Berita.'],
            payload: $payload,
        );
    }

    /**
     * Validate up to 20 draft articles and return one consolidated confirmation proposal.
     *
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    public function buildBatchCreatePostsProposal(array $args): array
    {
        $validator = Validator::make(
            $args,
            [
                'articles' => ['required', 'array', 'min:1', 'max:20'],
                'articles.*.title' => ['required', 'string', 'max:150'],
                'articles.*.category' => ['required', Rule::in(array_keys(Post::CATEGORIES))],
                'articles.*.excerpt' => ['nullable', 'string', 'max:400'],
                'articles.*.body_html' => ['required', 'string', 'max:30000'],
                'articles.*.cover_url' => ['nullable', 'string', 'max:500'],
                'skip_duplicates' => ['nullable', 'boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $skipDuplicates = array_key_exists('skip_duplicates', $data) ? (bool) $data['skip_duplicates'] : true;

        $existingTitles = Post::query()
            ->pluck('title')
            ->map(fn (string $t) => mb_strtolower(trim($t)))
            ->all();
        $existingSlugs = Post::query()->pluck('slug')->all();

        $seenTitles = array_flip($existingTitles);
        $seenSlugs = array_flip($existingSlugs);

        $readyArticles = [];
        $skippedTitles = [];

        foreach ($data['articles'] as $idx => $rawArticle) {
            $title = trim((string) $rawArticle['title']);
            $normalizedTitle = mb_strtolower($title);
            $baseSlug = Str::slug($title) ?: 'berita';

            if ($skipDuplicates && (isset($seenTitles[$normalizedTitle]) || isset($seenSlugs[$baseSlug]))) {
                $skippedTitles[] = $title;

                continue;
            }

            $coverUrl = isset($rawArticle['cover_url']) ? trim((string) $rawArticle['cover_url']) : '';
            $cover = $this->resolveExistingStorageUrl($coverUrl);
            if ($coverUrl !== '' && $cover === null) {
                $itemNumber = $idx + 1;

                return [
                    'kind' => 'error',
                    'output' => ['error' => "Artikel ke-{$itemNumber} (\"{$title}\") memakai cover_url yang tidak ditemukan di galeri server."],
                ];
            }

            $cleanBody = $this->sanitizer->clean($this->ensureHtmlParagraphs((string) $rawArticle['body_html']));
            $excerpt = trim((string) ($rawArticle['excerpt'] ?? '')) ?: Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($cleanBody)) ?: ''), 180);

            $seenTitles[$normalizedTitle] = true;
            $seenSlugs[$baseSlug] = true;

            $readyArticles[] = [
                'title' => $title,
                'category' => (string) $rawArticle['category'],
                'excerpt' => $excerpt,
                'body' => $cleanBody,
                'cover' => $cover,
                'is_featured' => false,
                'status' => Post::STATUS_DRAFT,
            ];
        }

        if (count($readyArticles) === 0) {
            return [
                'kind' => 'error',
                'output' => ['error' => 'Semua artikel dalam batch dilewati karena judul atau slug sudah ada di website.'],
            ];
        }

        $afterSummary = [
            'Jumlah Draf Baru' => count($readyArticles).' artikel (semua berstatus Draf)',
        ];
        foreach (array_slice($readyArticles, 0, 10) as $i => $article) {
            $num = $i + 1;
            $coverNote = $article['cover'] ? ' + Foto' : '';
            $afterSummary["Artikel {$num}"] = $article['title'].' ('.Post::CATEGORIES[$article['category']].$coverNote.')';
        }
        if (count($readyArticles) > 10) {
            $afterSummary['Lainnya'] = '+'.(count($readyArticles) - 10).' artikel lagi';
        }

        $warnings = ['Semua artikel akan disimpan sebagai Draf. Admin tetap meninjau & menekan Terbitkan di menu Berita.'];
        if (count($skippedTitles) > 0) {
            $warnings[] = count($skippedTitles).' artikel dilewati karena duplikat: '.implode(', ', array_slice($skippedTitles, 0, 5));
        }

        return $this->makeProposal(
            tool: 'propose_batch_post_drafts',
            permission: AdminPermissions::MANAGE_POSTS,
            module: 'Berita & Pengumuman',
            actionLabel: 'Impor Batch '.count($readyArticles).' Draf Berita',
            summary: 'Menyiapkan '.count($readyArticles).' draf berita baru sekaligus'.(count($skippedTitles) > 0 ? ' ('.count($skippedTitles).' duplikat dilewati)' : '').'.',
            before: ['Status' => 'Belum ada draf baru dibuat untuk batch ini'],
            after: $afterSummary,
            warnings: $warnings,
            payload: [
                'articles' => $readyArticles,
                'skip_duplicates' => $skipDuplicates,
                'skipped_titles' => $skippedTitles,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildUpdatePostProposal(array $args): array
    {
        $postId = (int) ($args['post_id'] ?? 0);
        $post = Post::query()->find($postId);
        if (! $post) {
            return ['kind' => 'error', 'output' => ['error' => 'Berita dengan ID tersebut tidak ditemukan. Panggil list_posts terlebih dahulu.']];
        }

        $merged = [
            'title' => $args['title'] ?? $post->title,
            'category' => $args['category'] ?? $post->category,
            'excerpt' => $args['excerpt'] ?? $post->excerpt,
            'body_html' => $args['body_html'] ?? $post->body,
            'cover_url' => $args['cover_url'] ?? null,
        ];

        $validator = Validator::make(
            $merged,
            [
                'title' => ['required', 'string', 'max:150'],
                'category' => ['required', Rule::in(array_keys(Post::CATEGORIES))],
                'excerpt' => ['nullable', 'string', 'max:400'],
                'body_html' => ['required', 'string', 'max:30000'],
                'cover_url' => ['nullable', 'string', 'max:500'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $cleanBody = $this->sanitizer->clean($this->ensureHtmlParagraphs((string) $data['body_html']));
        $cover = $this->resolveExistingStorageUrl($data['cover_url'] ?? null);
        if (($data['cover_url'] ?? '') !== '' && $cover === null) {
            return ['kind' => 'error', 'output' => ['error' => 'Path gambar sampul tidak ditemukan di galeri server. Panggil list_media terlebih dahulu.']];
        }

        $warnings = $post->status === Post::STATUS_PUBLISHED
            ? ['Perhatian: Artikel ini berstatus Tayang Publik. Perubahan akan langsung terlihat di halaman berita.']
            : [];

        $payload = [
            'post_id' => $post->id,
            'title' => trim((string) $data['title']),
            'slug' => $post->slug,
            'category' => (string) $data['category'],
            'excerpt' => trim((string) ($data['excerpt'] ?? '')) ?: Str::limit(trim(strip_tags($cleanBody)), 180),
            'body' => $cleanBody,
            'cover' => $cover ?? $post->cover,
            'is_featured' => $post->is_featured,
            'status' => $post->status,
            'published_at' => $post->published_at?->toDateTimeString(),
        ];

        return $this->makeProposal(
            tool: 'propose_update_post_draft',
            permission: AdminPermissions::MANAGE_POSTS,
            module: 'Berita & Pengumuman',
            actionLabel: "Perbarui Berita #{$post->id}",
            summary: "Memperbarui isi berita \"{$post->title}\".",
            before: [
                'Judul' => $post->title,
                'Kategori' => Post::CATEGORIES[$post->category] ?? $post->category,
                'Status' => $post->status === Post::STATUS_PUBLISHED ? 'Tayang Publik' : 'Draf',
            ],
            after: [
                'Judul' => $payload['title'],
                'Kategori' => Post::CATEGORIES[$payload['category']],
                'Ringkasan' => $payload['excerpt'],
                'Status' => $post->status === Post::STATUS_PUBLISHED ? 'Tayang Publik' : 'Draf',
                'Gambar Sampul' => $payload['cover'] ?: '(Tetap tanpa gambar)',
            ],
            warnings: $warnings,
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildUpsertVideoProposal(array $args): array
    {
        $videoId = isset($args['video_id']) && (int) $args['video_id'] > 0 ? (int) $args['video_id'] : null;
        $existing = $videoId ? Video::query()->find($videoId) : null;
        if ($videoId && ! $existing) {
            return ['kind' => 'error', 'output' => ['error' => 'Video dengan ID tersebut tidak ditemukan.']];
        }

        $merged = [
            'title' => $args['title'] ?? $existing?->title,
            'youtube_url' => $args['youtube_url'] ?? $existing?->youtube_url,
            'sort_order' => $args['sort_order'] ?? null,
            'is_visible' => $args['is_visible'] ?? null,
        ];

        $validator = Validator::make(
            $merged,
            [
                'title' => ['required', 'string', 'max:150'],
                'youtube_url' => ValidationRules::youtubeUrl(required: true),
                'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
                'is_visible' => ['nullable', 'boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $payload = [
            'video_id' => $existing?->id,
            'title' => trim((string) $data['title']),
            'youtube_url' => trim((string) $data['youtube_url']),
            'sort_order' => (int) ($data['sort_order'] ?? $existing?->sort_order ?? (Video::query()->max('sort_order') + 1)),
            'is_visible' => ($data['is_visible'] ?? null) !== null ? (bool) $data['is_visible'] : ($existing?->is_visible ?? true),
        ];

        return $this->makeProposal(
            tool: 'propose_upsert_video',
            permission: AdminPermissions::MANAGE_VIDEOS,
            module: 'Video Kegiatan',
            actionLabel: $existing ? "Perbarui Video #{$existing->id}" : 'Tambah Video YouTube Baru',
            summary: ($existing ? 'Memperbarui video ' : 'Menambahkan video ').'"'.$payload['title'].'"',
            before: $existing
                ? ['Judul' => $existing->title, 'Tautan' => $existing->youtube_url, 'Tampil' => $existing->is_visible ? 'Ya' : 'Sembunyi']
                : ['Status' => 'Video baru (belum ada di daftar)'],
            after: [
                'Judul' => $payload['title'],
                'Tautan' => $payload['youtube_url'],
                'Urutan' => (string) $payload['sort_order'],
                'Tampil' => $payload['is_visible'] ? 'Ya' : 'Sembunyi',
            ],
            warnings: [],
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildUpsertProgramProposal(array $args): array
    {
        $programId = isset($args['program_id']) && (int) $args['program_id'] > 0 ? (int) $args['program_id'] : null;
        $existing = $programId ? Program::query()->find($programId) : null;
        if ($programId && ! $existing) {
            return ['kind' => 'error', 'output' => ['error' => 'Program pendidikan dengan ID tersebut tidak ditemukan.']];
        }

        $merged = [
            'name' => $args['name'] ?? $existing?->name,
            'level' => $args['level'] ?? $existing?->level,
            'description' => $args['description'] ?? $existing?->description,
            'daily_activities' => $args['daily_activities'] ?? $existing?->daily_activities,
            'sort_order' => $args['sort_order'] ?? null,
            'is_active' => $args['is_active'] ?? null,
        ];

        $validator = Validator::make(
            $merged,
            [
                'name' => ['required', 'string', 'max:120'],
                'level' => ['required', 'string', 'max:80'],
                'description' => ['nullable', 'string', 'max:3000'],
                'daily_activities' => ['nullable', 'string', 'max:3000'],
                'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
                'is_active' => ['nullable', 'boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $payload = [
            'program_id' => $existing?->id,
            'name' => trim((string) $data['name']),
            'level' => trim((string) $data['level']),
            'description' => trim((string) ($data['description'] ?? '')),
            'daily_activities' => trim((string) ($data['daily_activities'] ?? '')),
            'sort_order' => (int) ($data['sort_order'] ?? $existing?->sort_order ?? (Program::query()->max('sort_order') + 1)),
            'is_active' => ($data['is_active'] ?? null) !== null ? (bool) $data['is_active'] : ($existing?->is_active ?? true),
        ];

        return $this->makeProposal(
            tool: 'propose_upsert_program',
            permission: AdminPermissions::MANAGE_PROGRAMS,
            module: 'Program Pendidikan',
            actionLabel: $existing ? "Perbarui Program #{$existing->id}" : 'Tambah Program Pendidikan Baru',
            summary: "{$payload['level']} - {$payload['name']}",
            before: $existing
                ? ['Jenjang' => $existing->level, 'Nama' => $existing->name, 'Aktif' => $existing->is_active ? 'Ya' : 'Tidak']
                : ['Status' => 'Program baru'],
            after: [
                'Jenjang' => $payload['level'],
                'Nama' => $payload['name'],
                'Deskripsi' => Str::limit($payload['description'] ?: '-', 160),
                'Aktif' => $payload['is_active'] ? 'Ya' : 'Tidak',
            ],
            warnings: [],
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildUpsertScheduleProposal(array $args): array
    {
        $scheduleId = isset($args['schedule_id']) && (int) $args['schedule_id'] > 0 ? (int) $args['schedule_id'] : null;
        $existing = $scheduleId ? DailySchedule::query()->find($scheduleId) : null;
        if ($scheduleId && ! $existing) {
            return ['kind' => 'error', 'output' => ['error' => 'Jadwal dengan ID tersebut tidak ditemukan.']];
        }

        $rawProgramId = array_key_exists('program_id', $args) ? $args['program_id'] : $existing?->program_id;
        $normalizedProgramId = is_numeric($rawProgramId) && (int) $rawProgramId > 0 ? (int) $rawProgramId : null;

        $merged = [
            'program_id' => $normalizedProgramId,
            'time_range' => $args['time_range'] ?? $existing?->time_range,
            'activity' => $args['activity'] ?? $existing?->activity,
            'description' => $args['description'] ?? $existing?->description,
            'sort_order' => $args['sort_order'] ?? null,
        ];

        $validator = Validator::make(
            $merged,
            [
                'program_id' => ['nullable', 'integer', 'exists:programs,id'],
                'time_range' => ['required', 'string', 'max:50'],
                'activity' => ['required', 'string', 'max:150'],
                'description' => ['nullable', 'string', 'max:500'],
                'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $programId = isset($data['program_id']) && (int) $data['program_id'] > 0 ? (int) $data['program_id'] : null;
        $programName = $programId ? (string) (Program::query()->whereKey($programId)->value('level') ?? 'Jenjang') : 'Jadwal Umum Pondok';

        $payload = [
            'schedule_id' => $existing?->id,
            'program_id' => $programId,
            'time_range' => trim((string) $data['time_range']),
            'activity' => trim((string) $data['activity']),
            'description' => trim((string) ($data['description'] ?? '')),
            'sort_order' => (int) ($data['sort_order'] ?? $existing?->sort_order ?? (DailySchedule::query()->max('sort_order') + 1)),
        ];

        return $this->makeProposal(
            tool: 'propose_upsert_schedule',
            permission: AdminPermissions::MANAGE_PROGRAMS,
            module: 'Program & Jadwal',
            actionLabel: $existing ? "Perbarui Jadwal #{$existing->id}" : 'Tambah Jadwal Harian Baru',
            summary: "{$payload['time_range']} - {$payload['activity']} ({$programName})",
            before: $existing
                ? ['Waktu' => $existing->time_range, 'Kegiatan' => $existing->activity, 'Keterangan' => (string) ($existing->description ?? '-')]
                : ['Status' => 'Jadwal baru'],
            after: [
                'Kategori' => $programName,
                'Waktu' => $payload['time_range'],
                'Kegiatan' => $payload['activity'],
                'Keterangan' => $payload['description'] !== '' ? $payload['description'] : '-',
            ],
            warnings: [],
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildUpsertFaqProposal(array $args): array
    {
        $faqId = isset($args['faq_id']) && (int) $args['faq_id'] > 0 ? (int) $args['faq_id'] : null;
        $existing = $faqId ? Faq::query()->find($faqId) : null;
        if ($faqId && ! $existing) {
            return ['kind' => 'error', 'output' => ['error' => 'FAQ dengan ID tersebut tidak ditemukan.']];
        }

        $merged = [
            'question' => $args['question'] ?? $existing?->question,
            'answer' => $args['answer'] ?? $existing?->answer,
            'sort_order' => $args['sort_order'] ?? null,
        ];

        $validator = Validator::make(
            $merged,
            [
                'question' => ['required', 'string', 'max:255'],
                'answer' => ['required', 'string', 'max:3000'],
                'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $payload = [
            'faq_id' => $existing?->id,
            'question' => trim((string) $data['question']),
            'answer' => trim((string) $data['answer']),
            'sort_order' => (int) ($data['sort_order'] ?? $existing?->sort_order ?? (Faq::query()->max('sort_order') + 1)),
        ];

        return $this->makeProposal(
            tool: 'propose_upsert_faq',
            permission: AdminPermissions::MANAGE_PSB,
            module: 'PSB & FAQ',
            actionLabel: $existing ? "Perbarui FAQ #{$existing->id}" : 'Tambah FAQ PSB Baru',
            summary: $payload['question'],
            before: $existing
                ? ['Pertanyaan' => $existing->question, 'Jawaban' => Str::limit($existing->answer, 140)]
                : ['Status' => 'Pertanyaan FAQ baru'],
            after: [
                'Pertanyaan' => $payload['question'],
                'Jawaban' => Str::limit($payload['answer'], 180),
            ],
            warnings: [],
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildUpdateHeroTextProposal(array $args): array
    {
        $hero = Page::query()->where('key', 'hero')->first();
        $merged = [
            'title' => $args['title'] ?? ($hero?->title ?: 'Pondok Pesantren Kun Karima'),
            'subtitle' => $args['subtitle'] ?? null,
            'cta_label' => $args['cta_label'] ?? null,
            'highlights' => $args['highlights'] ?? null,
        ];

        $validator = Validator::make(
            $merged,
            [
                'title' => ['required', 'string', 'max:150'],
                'subtitle' => ['nullable', 'string', 'max:300'],
                'cta_label' => ['nullable', 'string', 'max:60'],
                'highlights' => ['nullable', 'array', 'max:6'],
                'highlights.*' => ['nullable', 'string', 'max:120'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $highlights = collect($data['highlights'] ?? ($hero?->content['highlights'] ?? []))
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->all();

        $payload = [
            'title' => trim((string) $data['title']),
            'subtitle' => trim((string) ($data['subtitle'] ?? ($hero?->content['subtitle'] ?? ''))),
            'cta_label' => trim((string) ($data['cta_label'] ?? ($hero?->content['cta_label'] ?? 'Daftar Santri Baru'))),
            'highlights' => $highlights,
        ];

        return $this->makeProposal(
            tool: 'propose_update_hero_text',
            permission: AdminPermissions::MANAGE_PAGES,
            module: 'Halaman Hero',
            actionLabel: 'Perbarui Teks Hero Beranda',
            summary: "Memperbarui judul/keunggulan Hero beranda menjadi \"{$payload['title']}\".",
            before: [
                'Judul Utama' => $hero?->title ?? 'Pondok Pesantren Kun Karima',
                'Poin Keunggulan' => implode(', ', $hero?->content['highlights'] ?? []) ?: '-',
            ],
            after: [
                'Judul Utama' => $payload['title'],
                'Poin Keunggulan' => implode(', ', $highlights) ?: '-',
            ],
            warnings: ['Judul kaligrafi Arab dan foto carousel Hero tetap dipertahankan dan tidak diubah.'],
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildUpdatePortalSlidesProposal(array $args): array
    {
        $validator = Validator::make(
            $args,
            [
                'slides' => ['required', 'array', 'min:1', 'max:8'],
                'slides.*.kicker' => ['nullable', 'string', 'max:80'],
                'slides.*.title' => ['required', 'string', 'max:100'],
                'slides.*.description' => ['nullable', 'string', 'max:240'],
                'slides.*.cta' => ['required', 'string', 'max:50'],
                'slides.*.href' => [
                    'required',
                    'string',
                    'max:300',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $url = trim((string) $value);
                        $isRelative = str_starts_with($url, '/') && ! str_starts_with($url, '//');
                        $isHttp = str_starts_with($url, 'https://') || str_starts_with($url, 'http://');
                        if (! $isRelative && ! $isHttp) {
                            $fail('Tujuan tautan harus diawali tanda / atau https://');
                        }
                    },
                ],
                'slides.*.theme' => ['required', Rule::in(['maroon', 'cream', 'emerald', 'gold'])],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $slides = collect($data['slides'])
            ->map(fn (array $s) => [
                'kicker' => trim((string) ($s['kicker'] ?? '')),
                'title' => trim((string) $s['title']),
                'description' => trim((string) ($s['description'] ?? '')),
                'cta' => trim((string) $s['cta']),
                'href' => trim((string) $s['href']),
                'theme' => (string) $s['theme'],
            ])
            ->values()
            ->all();

        $portal = Page::query()->where('key', 'portal')->first();
        $existingSlides = $portal?->content['slides'] ?? [];

        return $this->makeProposal(
            tool: 'propose_update_portal_slides',
            permission: AdminPermissions::MANAGE_PAGES,
            module: 'Slider Layanan Utama',
            actionLabel: 'Perbarui Kartu Slider Layanan',
            summary: 'Mengatur '.count($slides).' kartu pada Slider Layanan Utama di beranda.',
            before: ['Jumlah Kartu Sebelumnya' => count($existingSlides) > 0 ? count($existingSlides).' kartu kustom' : '3 kartu bawaan sistem'],
            after: [
                'Jumlah Kartu Baru' => count($slides).' kartu',
                'Daftar Judul' => collect($slides)->pluck('title')->implode(' | '),
            ],
            warnings: [],
            payload: ['slides' => $slides],
        );
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array{kind: 'proposal'|'error', output: array<string, mixed>, proposal?: array<string, mixed>}
     */
    private function buildUpdateProfileTextProposal(array $args): array
    {
        $profil = Page::query()->where('key', 'profil')->first();
        $content = is_array($profil?->content) ? $profil->content : [];

        $merged = [
            'title' => $args['title'] ?? ($profil?->title ?: 'Profil Pondok Pesantren Kun Karima'),
            'history' => array_key_exists('history', $args) ? $args['history'] : ($content['history'] ?? ''),
            'vision' => array_key_exists('vision', $args) ? $args['vision'] : ($content['vision'] ?? ''),
            'missions' => array_key_exists('missions', $args) ? $args['missions'] : ($content['missions'] ?? []),
            'legality' => array_key_exists('legality', $args) ? $args['legality'] : ($content['legality'] ?? ''),
        ];

        $validator = Validator::make(
            $merged,
            [
                'title' => ['required', 'string', 'max:150'],
                'history' => ['nullable', 'string', 'max:5000'],
                'vision' => ['nullable', 'string', 'max:1000'],
                'missions' => ['nullable', 'array', 'max:12'],
                'missions.*' => ['nullable', 'string', 'max:300'],
                'legality' => ['nullable', 'string', 'max:1000'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $missions = collect($data['missions'] ?? [])
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->all();

        $payload = [
            'title' => trim((string) $data['title']),
            'history' => trim((string) ($data['history'] ?? '')),
            'vision' => trim((string) ($data['vision'] ?? '')),
            'missions' => $missions,
            'legality' => trim((string) ($data['legality'] ?? '')),
        ];

        return $this->makeProposal(
            tool: 'propose_update_profile_text',
            permission: AdminPermissions::MANAGE_PAGES,
            module: 'Halaman Profil',
            actionLabel: 'Perbarui Teks Profil Pondok',
            summary: "Memperbarui profil \"{$payload['title']}\".",
            before: [
                'Judul Profil' => $profil?->title ?? 'Profil Pondok Pesantren Kun Karima',
                'Visi' => Str::limit((string) ($content['vision'] ?? '-'), 140),
                'Jumlah Misi' => count($content['missions'] ?? []).' poin',
            ],
            after: [
                'Judul Profil' => $payload['title'],
                'Visi' => Str::limit($payload['vision'] ?: '-', 140),
                'Jumlah Misi' => count($missions).' poin',
            ],
            warnings: ['Foto profil utama dan data/foto pengasuh tetap dipertahankan.'],
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitCreatePost(User $user, array $payload): array
    {
        $post = $this->postService->createPost($user, $payload);

        return [
            'message' => "Draf berita \"{$post->title}\" berhasil disimpan.",
            'redirect_url' => route('admin.posts.edit', $post, false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitBatchCreatePosts(User $user, array $payload): array
    {
        $articles = is_array($payload['articles'] ?? null) ? $payload['articles'] : [];
        $skipDuplicates = (bool) ($payload['skip_duplicates'] ?? true);

        $createdCount = 0;
        $skippedCount = count($payload['skipped_titles'] ?? []);

        DB::transaction(function () use ($user, $articles, $skipDuplicates, &$createdCount, &$skippedCount): void {
            foreach ($articles as $article) {
                $title = trim((string) ($article['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                if ($skipDuplicates) {
                    $baseSlug = Str::slug($title) ?: 'berita';
                    $exists = Post::query()
                        ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($title)])
                        ->orWhere('slug', $baseSlug)
                        ->exists();

                    if ($exists) {
                        $skippedCount++;

                        continue;
                    }
                }

                $this->postService->createPost($user, $article);
                $createdCount++;
            }
        });

        $msg = "{$createdCount} draf berita berhasil disimpan.";
        if ($skippedCount > 0) {
            $msg .= " ({$skippedCount} artikel dilewati karena duplikat.)";
        }

        return [
            'message' => $msg,
            'redirect_url' => route('admin.posts.index', ['status' => Post::STATUS_DRAFT], false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitUpdatePost(array $payload): array
    {
        $post = Post::query()->findOrFail((int) ($payload['post_id'] ?? 0));
        $updated = $this->postService->updatePost($post, $payload);

        return [
            'message' => "Berita \"{$updated->title}\" berhasil diperbarui.",
            'redirect_url' => route('admin.posts.edit', $updated, false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitUpsertVideo(array $payload): array
    {
        $videoId = $payload['video_id'] ?? null;
        if ($videoId) {
            $video = Video::query()->findOrFail((int) $videoId);
            $this->videoService->updateVideo($video, $payload);

            return [
                'message' => "Video \"{$payload['title']}\" berhasil diperbarui.",
                'redirect_url' => route('admin.videos.index', [], false),
            ];
        }

        $video = $this->videoService->createVideo($payload);

        return [
            'message' => "Video \"{$video->title}\" berhasil ditambahkan.",
            'redirect_url' => route('admin.videos.index', [], false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitUpsertProgram(array $payload): array
    {
        $programId = $payload['program_id'] ?? null;
        if ($programId) {
            $program = Program::query()->findOrFail((int) $programId);
            $this->programService->updateProgram($program, $payload);

            return [
                'message' => "Program \"{$payload['level']} - {$payload['name']}\" berhasil diperbarui.",
                'redirect_url' => route('admin.programs.index', [], false),
            ];
        }

        $program = $this->programService->createProgram($payload);

        return [
            'message' => "Program \"{$program->level} - {$program->name}\" berhasil ditambahkan.",
            'redirect_url' => route('admin.programs.index', [], false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitUpsertSchedule(array $payload): array
    {
        $scheduleId = $payload['schedule_id'] ?? null;
        if ($scheduleId) {
            $schedule = DailySchedule::query()->findOrFail((int) $scheduleId);
            $this->programService->updateSchedule($schedule, $payload);

            return [
                'message' => "Jadwal \"{$payload['activity']}\" berhasil diperbarui.",
                'redirect_url' => route('admin.programs.index', [], false),
            ];
        }

        $schedule = $this->programService->createSchedule($payload);

        return [
            'message' => "Jadwal \"{$schedule->activity}\" berhasil ditambahkan.",
            'redirect_url' => route('admin.programs.index', [], false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitUpsertFaq(array $payload): array
    {
        $faqId = $payload['faq_id'] ?? null;
        if ($faqId) {
            $faq = Faq::query()->findOrFail((int) $faqId);
            $this->psbService->updateFaq($faq, $payload);

            return [
                'message' => 'FAQ PSB berhasil diperbarui.',
                'redirect_url' => route('admin.psb.index', [], false),
            ];
        }

        $this->psbService->createFaq($payload);

        return [
            'message' => 'FAQ PSB baru berhasil ditambahkan.',
            'redirect_url' => route('admin.psb.index', [], false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitUpdateHeroText(array $payload): array
    {
        $this->pageService->updateHeroText($payload);

        return [
            'message' => 'Teks Hero beranda berhasil diperbarui.',
            'redirect_url' => route('admin.pages.index', [], false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitUpdatePortalSlides(array $payload): array
    {
        $this->pageService->updatePortal($payload['slides'] ?? []);

        return [
            'message' => 'Slider Layanan Utama berhasil diperbarui.',
            'redirect_url' => route('admin.pages.index', [], false),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitUpdateProfileText(array $payload): array
    {
        $this->pageService->updateProfileText($payload);

        return [
            'message' => 'Teks Profil Pondok berhasil diperbarui.',
            'redirect_url' => route('admin.pages.index', [], false),
        ];
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $payload
     * @return array{kind: 'proposal', output: array<string, mixed>, proposal: array<string, mixed>}
     */
    private function makeProposal(
        string $tool,
        string $permission,
        string $module,
        string $actionLabel,
        string $summary,
        array $before,
        array $after,
        array $warnings,
        array $payload,
    ): array {
        $proposalId = (string) Str::uuid();
        $proposal = [
            'id' => $proposalId,
            'tool' => $tool,
            'permission' => $permission,
            'module' => $module,
            'action_label' => $actionLabel,
            'summary' => $summary,
            'before' => $before,
            'after' => $after,
            'warnings' => $warnings,
            'payload' => $payload,
        ];

        return [
            'kind' => 'proposal',
            'proposal' => $proposal,
            'output' => [
                'status' => 'proposal_created',
                'proposal_id' => $proposalId,
                'action_label' => $actionLabel,
                'summary' => $summary,
                'note' => 'Belum tersimpan ke database. Minta pengguna meninjau kartu pratinjau lalu menekan Terapkan Perubahan.',
            ],
        ];
    }

    private function resolveExistingStorageUrl(?string $candidate): ?string
    {
        $trimmed = trim((string) $candidate);
        if ($trimmed === '') {
            return null;
        }

        foreach ($this->mediaService->listImages(100) as $img) {
            if ($img['url'] === $trimmed || '/storage/'.$img['path'] === $trimmed) {
                return $img['url'];
            }
        }

        $relative = str_starts_with($trimmed, '/storage/')
            ? ltrim(substr($trimmed, strlen('/storage/')), '/')
            : ltrim($trimmed, '/');

        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }

        $folder = explode('/', $relative)[0] ?? '';
        if (! in_array($folder, MediaLibraryService::IMAGE_DIRECTORIES, true)) {
            return null;
        }

        return Storage::disk('public')->exists($relative) ? Storage::url($relative) : null;
    }

    private function ensureHtmlParagraphs(string $text): string
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/<(p|ul|ol|h[1-6]|blockquote)\b/i', $trimmed) === 1) {
            return $trimmed;
        }

        $paragraphs = preg_split("/\r\n\r\n|\n\n|\r\r/", $trimmed) ?: [$trimmed];

        return collect($paragraphs)
            ->map(fn (string $p) => '<p>'.nl2br(e(trim($p)), false).'</p>')
            ->implode("\n");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function allDeclarations(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_hero_and_portal',
                    'description' => 'Membaca data teks Hero beranda, daftar kartu Slider Layanan Utama, dan teks halaman Profil Pondok saat ini.',
                    'parameters' => ['type' => 'object', 'properties' => new \stdClass],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_media',
                    'description' => 'Melihat daftar file gambar yang sudah diunggah di server beserta URL /storage/... yang valid.',
                    'parameters' => ['type' => 'object', 'properties' => new \stdClass],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_posts',
                    'description' => 'Melihat daftar berita dan pengumuman terbaru beserta ID, judul, kategori, status, dan opsional isi HTML lengkap (body_html) untuk keperluan perapian artikel.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'post_id' => ['type' => 'integer', 'description' => 'Opsional. ID spesifik berita jika ingin membaca isi HTML lengkapnya (otomatis menyertakan body_html).'],
                            'include_body' => ['type' => 'boolean', 'description' => 'Opsional (default false, atau true jika post_id diisi). Sertakan isi HTML lengkap (body_html) hingga 5 artikel.'],
                            'status' => ['type' => 'string', 'enum' => ['draft', 'published']],
                            'search' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_videos',
                    'description' => 'Melihat daftar video YouTube kegiatan pondok beserta ID, URL, urutan, dan status tampil.',
                    'parameters' => ['type' => 'object', 'properties' => new \stdClass],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_programs_and_schedules',
                    'description' => 'Melihat daftar jenjang program pendidikan dan jadwal kegiatan harian santri.',
                    'parameters' => ['type' => 'object', 'properties' => new \stdClass],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_psb_and_faqs',
                    'description' => 'Melihat informasi periode PSB aktif dan daftar FAQ pendaftaran santri baru.',
                    'parameters' => ['type' => 'object', 'properties' => new \stdClass],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_create_post_draft',
                    'description' => 'Mengusulkan pembuatan draf berita baru (selalu berstatus draft, menunggu persetujuan admin).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string', 'description' => 'Judul artikel berita, maksimal 150 karakter.'],
                            'category' => ['type' => 'string', 'enum' => ['umum', 'wali_santri', 'alumni']],
                            'excerpt' => ['type' => 'string', 'description' => 'Ringkasan 1-2 kalimat, maksimal 400 karakter.'],
                            'body_html' => ['type' => 'string', 'description' => 'Isi berita dalam paragraf HTML bersih (<p>, <ul>, <li>, <strong>).'],
                            'cover_url' => ['type' => 'string', 'description' => 'Opsional. URL /storage/... yang persis ada dari hasil list_media atau lampiran user.'],
                        ],
                        'required' => ['title', 'category', 'body_html'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_batch_post_drafts',
                    'description' => 'Mengusulkan pembuatan 1 sampai 20 draf berita sekaligus dalam satu persetujuan dengan pengecekan anti-duplikasi.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'articles' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'title' => ['type' => 'string', 'description' => 'Judul artikel berita, maksimal 150 karakter.'],
                                        'category' => ['type' => 'string', 'enum' => ['umum', 'wali_santri', 'alumni']],
                                        'excerpt' => ['type' => 'string', 'description' => 'Opsional. Ringkasan 1-2 kalimat, maksimal 400 karakter.'],
                                        'body_html' => ['type' => 'string', 'description' => 'Isi berita dalam HTML bersih (<p>, <h2>, <ul>, <li>, <strong>, <img>).'],
                                        'cover_url' => ['type' => 'string', 'description' => 'Opsional. URL /storage/... yang sudah ada di server atau hasil upload media.'],
                                    ],
                                    'required' => ['title', 'category', 'body_html'],
                                ],
                            ],
                            'skip_duplicates' => ['type' => 'boolean', 'description' => 'Opsional (default true). Lewati artikel jika judul atau slug sudah ada di website.'],
                        ],
                        'required' => ['articles'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_update_post_draft',
                    'description' => 'Mengusulkan revisi berita yang sudah ada berdasarkan post_id dari list_posts. Cukup isi field yang ingin diubah.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'post_id' => ['type' => 'integer'],
                            'title' => ['type' => 'string'],
                            'category' => ['type' => 'string', 'enum' => ['umum', 'wali_santri', 'alumni']],
                            'excerpt' => ['type' => 'string'],
                            'body_html' => ['type' => 'string'],
                            'cover_url' => ['type' => 'string', 'description' => 'Opsional. URL /storage/... dari list_media atau lampiran user.'],
                        ],
                        'required' => ['post_id'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_upsert_video',
                    'description' => 'Mengusulkan penambahan atau pembaruan video YouTube kegiatan. Isi video_id untuk mengubah video yang ada.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'video_id' => ['type' => 'integer'],
                            'title' => ['type' => 'string'],
                            'youtube_url' => ['type' => 'string', 'description' => 'URL valid youtube.com atau youtu.be'],
                            'sort_order' => ['type' => 'integer'],
                            'is_visible' => ['type' => 'boolean'],
                        ],
                        'required' => ['title', 'youtube_url'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_upsert_program',
                    'description' => 'Mengusulkan penambahan atau pembaruan jenjang Program Pendidikan (isi program_id untuk edit yang sudah ada).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'program_id' => ['type' => 'integer'],
                            'level' => ['type' => 'string', 'description' => 'Misal: SMP Islam Terpadu, SMA IT, Tahfidz Takhassus'],
                            'name' => ['type' => 'string', 'description' => 'Nama/fokus program'],
                            'description' => ['type' => 'string'],
                            'daily_activities' => ['type' => 'string'],
                            'sort_order' => ['type' => 'integer'],
                            'is_active' => ['type' => 'boolean'],
                        ],
                        'required' => ['level', 'name'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_upsert_schedule',
                    'description' => 'Mengusulkan penambahan atau pembaruan jadwal harian santri (kosongkan atau isi 0 pada program_id untuk jadwal umum pondok).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'schedule_id' => ['type' => 'integer'],
                            'program_id' => ['type' => 'integer', 'description' => 'Opsional ID program dari list_programs_and_schedules; kosongkan untuk jadwal umum'],
                            'time_range' => ['type' => 'string', 'description' => 'Contoh: 04.30 - 05.30'],
                            'activity' => ['type' => 'string'],
                            'description' => ['type' => 'string'],
                            'sort_order' => ['type' => 'integer'],
                        ],
                        'required' => ['time_range', 'activity'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_upsert_faq',
                    'description' => 'Mengusulkan penambahan atau pembaruan FAQ pendaftaran santri baru (PSB).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'faq_id' => ['type' => 'integer'],
                            'question' => ['type' => 'string'],
                            'answer' => ['type' => 'string'],
                            'sort_order' => ['type' => 'integer'],
                        ],
                        'required' => ['question', 'answer'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_update_hero_text',
                    'description' => 'Mengusulkan perubahan judul utama, subjudul, tombol CTA, atau poin keunggulan di bagian Hero beranda (tidak mengubah kaligrafi Arab atau foto).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'subtitle' => ['type' => 'string'],
                            'cta_label' => ['type' => 'string'],
                            'highlights' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_update_profile_text',
                    'description' => 'Mengusulkan perubahan teks Sejarah, Visi, Misi, atau Legalitas di halaman Profil Pondok (tetap mempertahankan foto dan data pengasuh).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'history' => ['type' => 'string'],
                            'vision' => ['type' => 'string'],
                            'missions' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'legality' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'propose_update_portal_slides',
                    'description' => 'Mengusulkan pembaruan seluruh daftar kartu pada Slider Layanan Utama di beranda (1 sampai 8 kartu).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'slides' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'kicker' => ['type' => 'string'],
                                        'title' => ['type' => 'string'],
                                        'description' => ['type' => 'string'],
                                        'cta' => ['type' => 'string'],
                                        'href' => ['type' => 'string', 'description' => 'Path internal (/psb, /program, /donasi, /berita, /profil, /kontak) atau https://...'],
                                        'theme' => ['type' => 'string', 'enum' => ['maroon', 'cream', 'emerald', 'gold']],
                                    ],
                                    'required' => ['title', 'cta', 'href', 'theme'],
                                ],
                            ],
                        ],
                        'required' => ['slides'],
                    ],
                ],
            ],
        ];
    }
}
