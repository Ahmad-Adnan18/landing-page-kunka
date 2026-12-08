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
            'propose_update_post_draft' => [AdminPermissions::MANAGE_POSTS],
            'propose_upsert_video' => [AdminPermissions::MANAGE_VIDEOS],
            'propose_upsert_schedule' => [AdminPermissions::MANAGE_PROGRAMS],
            'propose_upsert_faq' => [AdminPermissions::MANAGE_PSB],
            'propose_update_hero_text' => [AdminPermissions::MANAGE_PAGES],
            'propose_update_portal_slides' => [AdminPermissions::MANAGE_PAGES],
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
            'propose_update_post_draft' => $this->buildUpdatePostProposal($args),
            'propose_upsert_video' => $this->buildUpsertVideoProposal($args),
            'propose_upsert_schedule' => $this->buildUpsertScheduleProposal($args),
            'propose_upsert_faq' => $this->buildUpsertFaqProposal($args),
            'propose_update_hero_text' => $this->buildUpdateHeroTextProposal($args),
            'propose_update_portal_slides' => $this->buildUpdatePortalSlidesProposal($args),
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
            'propose_update_post_draft' => $this->commitUpdatePost($payload),
            'propose_upsert_video' => $this->commitUpsertVideo($payload),
            'propose_upsert_schedule' => $this->commitUpsertSchedule($payload),
            'propose_upsert_faq' => $this->commitUpsertFaq($payload),
            'propose_update_hero_text' => $this->commitUpdateHeroText($payload),
            'propose_update_portal_slides' => $this->commitUpdatePortalSlides($payload),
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
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function readPosts(array $args): array
    {
        $status = in_array($args['status'] ?? '', [Post::STATUS_DRAFT, Post::STATUS_PUBLISHED], true)
            ? (string) $args['status']
            : null;
        $search = trim((string) ($args['search'] ?? ''));

        $posts = Post::query()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->latest('id')
            ->take(20)
            ->get(['id', 'title', 'slug', 'category', 'status', 'is_featured', 'excerpt', 'cover', 'published_at'])
            ->map(fn (Post $post) => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'category' => $post->category,
                'status' => $post->status,
                'is_featured' => $post->is_featured,
                'excerpt' => $post->excerpt,
                'cover' => $post->cover,
                'published_at' => $post->published_at?->format('Y-m-d'),
            ])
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
                ->get(['id', 'name', 'level', 'is_active', 'sort_order'])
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

        $validator = Validator::make(
            $args,
            [
                'title' => ['required', 'string', 'max:150'],
                'category' => ['required', Rule::in(array_keys(Post::CATEGORIES))],
                'excerpt' => ['nullable', 'string', 'max:400'],
                'body_html' => ['required', 'string', 'max:30000'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        if ($validator->fails()) {
            return ['kind' => 'error', 'output' => ['error' => $validator->errors()->first()]];
        }

        $data = $validator->validated();
        $cleanBody = $this->sanitizer->clean($this->ensureHtmlParagraphs((string) $data['body_html']));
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

        $validator = Validator::make(
            $args,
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
            'is_visible' => array_key_exists('is_visible', $data) ? (bool) $data['is_visible'] : ($existing?->is_visible ?? true),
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
    private function buildUpsertScheduleProposal(array $args): array
    {
        $scheduleId = isset($args['schedule_id']) && (int) $args['schedule_id'] > 0 ? (int) $args['schedule_id'] : null;
        $existing = $scheduleId ? DailySchedule::query()->find($scheduleId) : null;
        if ($scheduleId && ! $existing) {
            return ['kind' => 'error', 'output' => ['error' => 'Jadwal dengan ID tersebut tidak ditemukan.']];
        }

        $validator = Validator::make(
            $args,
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

        $validator = Validator::make(
            $args,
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
        $validator = Validator::make(
            $args,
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

        $hero = Page::query()->where('key', 'hero')->first();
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
     * @param  array<string, mixed>  $payload
     * @return array{message: string, redirect_url: string}
     */
    private function commitCreatePost(User $user, array $payload): array
    {
        $post = $this->postService->createPost($user, $payload);

        return [
            'message' => "Draf berita \"{$post->title}\" berhasil disimpan.",
            'redirect_url' => route('admin.posts.edit', $post),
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
            'redirect_url' => route('admin.posts.edit', $updated),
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
                'redirect_url' => route('admin.videos.index'),
            ];
        }

        $video = $this->videoService->createVideo($payload);

        return [
            'message' => "Video \"{$video->title}\" berhasil ditambahkan.",
            'redirect_url' => route('admin.videos.index'),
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
                'redirect_url' => route('admin.programs.index'),
            ];
        }

        $schedule = $this->programService->createSchedule($payload);

        return [
            'message' => "Jadwal \"{$schedule->activity}\" berhasil ditambahkan.",
            'redirect_url' => route('admin.programs.index'),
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
                'redirect_url' => route('admin.psb.index'),
            ];
        }

        $this->psbService->createFaq($payload);

        return [
            'message' => 'FAQ PSB baru berhasil ditambahkan.',
            'redirect_url' => route('admin.psb.index'),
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
            'redirect_url' => route('admin.pages.index'),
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
            'redirect_url' => route('admin.pages.index'),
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

        return null;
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
                    'description' => 'Membaca data teks Hero beranda dan daftar kartu Slider Layanan Utama saat ini.',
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
                    'description' => 'Melihat daftar berita dan pengumuman terbaru beserta ID, judul, kategori, dan status (draft/published).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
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
                    'name' => 'propose_update_post_draft',
                    'description' => 'Mengusulkan revisi teks berita yang sudah ada berdasarkan post_id dari list_posts.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'post_id' => ['type' => 'integer'],
                            'title' => ['type' => 'string'],
                            'category' => ['type' => 'string', 'enum' => ['umum', 'wali_santri', 'alumni']],
                            'excerpt' => ['type' => 'string'],
                            'body_html' => ['type' => 'string'],
                        ],
                        'required' => ['post_id', 'title', 'category', 'body_html'],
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
                    'name' => 'propose_upsert_schedule',
                    'description' => 'Mengusulkan penambahan atau pembaruan jadwal harian santri (umum jika program_id null).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'schedule_id' => ['type' => 'integer'],
                            'program_id' => ['type' => ['integer', 'null']],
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
                    'description' => 'Mengusulkan perubahan judul utama atau poin keunggulan di bagian Hero beranda (tidak mengubah kaligrafi Arab atau foto).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'subtitle' => ['type' => 'string'],
                            'cta_label' => ['type' => 'string'],
                            'highlights' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                        'required' => ['title'],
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
