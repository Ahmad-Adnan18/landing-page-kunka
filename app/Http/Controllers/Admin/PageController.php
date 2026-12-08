<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Program;
use App\Services\Cms\PageContentService;
use App\Services\PublicSiteService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages Hero, Portal Slider, and Profil structured content pages via PageContentService.
 */
class PageController extends Controller
{
    public function __construct(private readonly PageContentService $pageService) {}

    public function index(PublicSiteService $publicSite): Response
    {
        $hero = Page::query()->firstOrCreate(
            ['key' => 'hero'],
            ['title' => 'Pondok Pesantren Kun Karima', 'content' => []],
        );

        $portal = Page::query()->firstOrCreate(
            ['key' => 'portal'],
            ['title' => 'Slider Layanan Utama', 'content' => []],
        );

        $profil = Page::query()->firstOrCreate(
            ['key' => 'profil'],
            ['title' => 'Profil Pondok Pesantren Kun Karima', 'content' => []],
        );

        $psb = $publicSite->activePsbPeriod();
        $programLevels = Program::query()->active()->take(4)->pluck('level')->filter()->values()->all();
        $defaultPortalSlides = $publicSite->defaultPortalSlides($psb, $programLevels);

        return Inertia::render('admin/Pages', [
            'hero' => $hero,
            'portal' => $portal,
            'defaultPortalSlides' => $defaultPortalSlides,
            'profil' => $profil,
        ]);
    }

    public function updateHero(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            [
                'arabic_title' => ['nullable', 'string', 'max:150'],
                'title' => ['required', 'string', 'max:150'],
                'subtitle' => ['nullable', 'string', 'max:300'],
                'cta_label' => ['required', 'string', 'max:60'],
                'highlights' => ['nullable', 'array', 'max:6'],
                'highlights.*' => ['nullable', 'string', 'max:120'],
                'slides' => ['nullable', 'array', 'max:10'],
                'slides.*.title' => ['nullable', 'string', 'max:120'],
                'slides.*.subtitle' => ['nullable', 'string', 'max:200'],
                'slides.*.layout' => ['nullable', 'in:cutout,cover'],
                'slides.*.image' => ['nullable', 'string', 'max:500'],
                'slide_images' => ['nullable', 'array'],
                'slide_images.*' => ValidationRules::imageUpload(),
                'image' => ValidationRules::imageUpload(),
                'remove_image' => ['boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        $this->pageService->updateHero(
            $validated,
            $request->file('slide_images', []) ?: [],
            $request->file('image'),
            $request->boolean('remove_image'),
        );

        return back()->with('success', 'Konten Hero berhasil diperbarui.');
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            [
                'title' => ['required', 'string', 'max:150'],
                'history' => ['nullable', 'string', 'max:5000'],
                'vision' => ['nullable', 'string', 'max:1000'],
                'missions' => ['nullable', 'array', 'max:12'],
                'missions.*' => ['nullable', 'string', 'max:300'],
                'legality' => ['nullable', 'string', 'max:1000'],
                'caretakers' => ['nullable', 'array', 'max:20'],
                'caretakers.*.name' => ['required', 'string', 'max:120'],
                'caretakers.*.role' => ['nullable', 'string', 'max:120'],
                'caretakers.*.bio' => ['nullable', 'string', 'max:600'],
                'caretakers.*.photo' => ['nullable', 'string', 'max:500'],
                'caretaker_photos' => ['nullable', 'array'],
                'caretaker_photos.*' => ValidationRules::imageUpload(),
                'image' => ValidationRules::imageUpload(),
                'remove_image' => ['boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        $this->pageService->updateProfile(
            $validated,
            $request->file('caretaker_photos', []) ?: [],
            $request->file('image'),
            $request->boolean('remove_image'),
        );

        return back()->with('success', 'Konten Profil pondok berhasil diperbarui.');
    }

    public function updatePortal(Request $request): RedirectResponse
    {
        $validated = $request->validate(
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
                            $fail('Tujuan tautan harus diawali tanda / (contoh: /psb) atau https://');
                        }
                    },
                ],
                'slides.*.theme' => ['required', 'in:maroon,cream,emerald,gold'],
            ],
            [
                ...ValidationRules::messages(),
                'slides.min' => 'Minimal harus ada :min kartu pada Slider Layanan Utama.',
                'slides.*.title.required' => 'Judul kartu slide wajib diisi.',
                'slides.*.cta.required' => 'Tulisan tombol slide wajib diisi.',
                'slides.*.href.required' => 'Tujuan tautan slide wajib dipilih atau diisi.',
            ],
            [
                ...ValidationRules::attributes(),
                'slides.*.kicker' => 'label kecil',
                'slides.*.title' => 'judul kartu',
                'slides.*.description' => 'keterangan singkat',
                'slides.*.cta' => 'tulisan tombol',
                'slides.*.href' => 'tujuan tautan',
                'slides.*.theme' => 'tema warna',
            ],
        );

        $this->pageService->updatePortal($validated['slides']);

        return back()->with('success', 'Slider Layanan Utama berhasil diperbarui.');
    }
}
