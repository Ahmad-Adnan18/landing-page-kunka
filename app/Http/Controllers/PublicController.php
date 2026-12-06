<?php

namespace App\Http\Controllers;

use App\Models\DailySchedule;
use App\Models\DonationProgram;
use App\Models\Faq;
use App\Models\Page;
use App\Models\Post;
use App\Models\Program;
use App\Models\Video;
use App\Services\PublicSiteService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders all SSR-enabled public pages for Pondok Pesantren Kun Karima.
 */
class PublicController extends Controller
{
    public function __construct(private readonly PublicSiteService $publicSite) {}

    public function home(): Response
    {
        $site = $this->publicSite->siteInfo();
        $hero = Page::query()->where('key', 'hero')->first();
        $portal = Page::query()->where('key', 'portal')->first();
        $profil = Page::query()->where('key', 'profil')->first();
        $psb = $this->publicSite->activePsbPeriod();

        $programs = Program::query()->active()->with('dailySchedules')->take(4)->get();
        $portalSlides = $this->publicSite->portalSlides(
            $portal,
            $psb,
            $programs->pluck('level')->filter()->values()->all(),
        );
        $generalSchedules = DailySchedule::query()->general()->take(5)->get();
        $faqs = Faq::query()->ordered()->take(4)->get();
        $donations = DonationProgram::query()->active()->take(3)->get()->map(fn (DonationProgram $item) => $this->transformDonation($item));

        $featuredPosts = Post::query()->published()->featured()->orderByDesc('published_at')->take(3)->get();
        $latestPosts = Post::query()
            ->published()
            ->when($featuredPosts->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $featuredPosts->pluck('id')))
            ->orderByDesc('published_at')
            ->take(3)
            ->get();

        $videos = Video::query()
            ->visible()
            ->take(4)
            ->get()
            ->map(fn (Video $video) => [
                'id' => $video->id,
                'title' => $video->title,
                'youtube_id' => $video->youtubeId(),
                'thumbnail_url' => $video->thumbnailUrl(),
            ])
            ->filter(fn (array $v) => $v['youtube_id'] !== null)
            ->values();

        $seo = $this->publicSite->buildSeo($site['name'], $site['tagline'], $hero?->image);

        return Inertia::render('public/Home', [
            'publicSite' => $site,
            'hero' => $hero,
            'portalSlides' => $portalSlides,
            'profilSummary' => [
                'title' => $profil?->title ?? 'Profil Pondok',
                'history' => Str::limit((string) ($profil?->content['history'] ?? ''), 260),
                'vision' => $profil?->content['vision'] ?? '',
                'image' => $profil?->image,
            ],
            'psb' => $psb,
            'programs' => $programs,
            'generalSchedules' => $generalSchedules,
            'faqs' => $faqs,
            'donations' => $donations,
            'featuredPosts' => $featuredPosts->map(fn (Post $p) => $this->transformPostCard($p)),
            'latestPosts' => $latestPosts->map(fn (Post $p) => $this->transformPostCard($p)),
            'videos' => $videos,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function profil(): Response
    {
        $site = $this->publicSite->siteInfo();
        $profil = Page::query()->where('key', 'profil')->first();

        $seo = $this->publicSite->buildSeo(
            'Profil Pondok',
            $profil?->content['vision'] ?? $profil?->content['history'] ?? $site['tagline'],
            $profil?->image,
        );

        return Inertia::render('public/Profil', [
            'publicSite' => $site,
            'profil' => $profil,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function program(): Response
    {
        $site = $this->publicSite->siteInfo();
        $programs = Program::query()
            ->active()
            ->with('dailySchedules')
            ->get();

        $generalSchedules = DailySchedule::query()->general()->get();

        $seo = $this->publicSite->buildSeo(
            'Program Pendidikan',
            'Informasi jenjang pendidikan, kurikulum, dan jadwal kegiatan harian santri di Pondok Pesantren Kun Karima.',
        );

        return Inertia::render('public/Program', [
            'publicSite' => $site,
            'programs' => $programs,
            'generalSchedules' => $generalSchedules,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function psb(): Response
    {
        $site = $this->publicSite->siteInfo();
        $psb = $this->publicSite->activePsbPeriod();
        $faqs = Faq::query()->ordered()->get();

        $seo = $this->publicSite->buildSeo(
            'Pendaftaran Santri Baru (PSB)',
            'Jadwal, persyaratan, rincian biaya, alur pendaftaran, dan brosur resmi Penerimaan Santri Baru Pondok Pesantren Kun Karima.',
            $psb?->banner_image,
        );

        return Inertia::render('public/Psb', [
            'publicSite' => $site,
            'psb' => $psb,
            'faqs' => $faqs,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function donasi(): Response
    {
        $site = $this->publicSite->siteInfo();
        $donations = DonationProgram::query()
            ->active()
            ->get()
            ->map(fn (DonationProgram $item) => $this->transformDonation($item));

        $seo = $this->publicSite->buildSeo(
            'Donasi & Wakaf',
            'Kanal resmi donasi, infak, dan wakaf Pondok Pesantren Kun Karima.',
        );

        return Inertia::render('public/Donasi', [
            'publicSite' => $site,
            'donations' => $donations,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function beritaIndex(Request $request): Response
    {
        $site = $this->publicSite->siteInfo();
        $category = $request->string('kategori')->toString();

        if ($category !== '' && ! array_key_exists($category, Post::CATEGORIES)) {
            $category = '';
        }

        $posts = Post::query()
            ->published()
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->paginate(9)
            ->withQueryString()
            ->through(fn (Post $post) => $this->transformPostCard($post));

        $seo = $this->publicSite->buildSeo(
            'Berita & Pengumuman',
            'Kabar terbaru Pondok Pesantren Kun Karima untuk umum, wali santri, dan alumni.',
        );

        return Inertia::render('public/BeritaIndex', [
            'publicSite' => $site,
            'posts' => $posts,
            'categories' => Post::CATEGORIES,
            'activeCategory' => $category,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function beritaShow(string $slug): Response
    {
        $site = $this->publicSite->siteInfo();

        $post = Post::query()
            ->published()
            ->with('author:id,name')
            ->where('slug', $slug)
            ->firstOrFail();

        $related = Post::query()
            ->published()
            ->where('id', '!=', $post->id)
            ->orderByRaw('CASE WHEN category = ? THEN 0 ELSE 1 END', [$post->category])
            ->orderByDesc('published_at')
            ->take(3)
            ->get()
            ->map(fn (Post $item) => $this->transformPostCard($item));

        $description = $post->excerpt ?: Str::limit(trim(strip_tags($post->body)), 160);
        $seo = $this->publicSite->buildSeo($post->title, $description, $post->cover, type: 'article');

        $shareUrl = route('public.berita.show', $post->slug);
        $whatsappShareUrl = 'https://wa.me/?text='.rawurlencode("{$post->title}\n{$shareUrl}");

        return Inertia::render('public/BeritaShow', [
            'publicSite' => $site,
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => $post->excerpt,
                'body' => $post->body,
                'cover' => $post->cover,
                'category' => $post->category,
                'category_label' => Post::CATEGORIES[$post->category] ?? $post->category,
                'published_at' => $post->published_at?->translatedFormat('d F Y'),
                'author_name' => $post->author?->name,
                'share_wa_url' => $whatsappShareUrl,
            ],
            'relatedPosts' => $related,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function kontak(): Response
    {
        $site = $this->publicSite->siteInfo();

        $seo = $this->publicSite->buildSeo(
            'Kontak & Lokasi',
            'Alamat resmi, peta lokasi, WhatsApp, dan media sosial Pondok Pesantren Kun Karima.',
        );

        return Inertia::render('public/Kontak', [
            'publicSite' => $site,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    /**
     * @return array<string, mixed>
     */
    private function transformDonation(DonationProgram $item): array
    {
        $actionUrl = $item->target_type === DonationProgram::TARGET_WEB
            ? $item->target_url
            : $this->publicSite->buildWhatsappUrl($item->wa_number, $item->wa_message);

        return [
            'id' => $item->id,
            'title' => $item->title,
            'description' => $item->description,
            'image' => $item->image,
            'target_type' => $item->target_type,
            'action_url' => $actionUrl,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transformPostCard(Post $post): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt ?: Str::limit(trim(strip_tags($post->body)), 130),
            'cover' => $post->cover,
            'category' => $post->category,
            'category_label' => Post::CATEGORIES[$post->category] ?? $post->category,
            'is_featured' => $post->is_featured,
            'published_at' => $post->published_at?->translatedFormat('d M Y'),
        ];
    }
}
