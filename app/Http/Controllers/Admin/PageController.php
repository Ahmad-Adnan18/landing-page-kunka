<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Program;
use App\Services\ImageService;
use App\Services\PublicSiteService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages Hero, Portal Slider, and Profil structured content pages.
 */
class PageController extends Controller
{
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

    public function updateHero(Request $request, ImageService $images): RedirectResponse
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

        $hero = Page::query()->firstOrNew(['key' => 'hero']);
        $imagePath = $hero->image;

        if ($request->boolean('remove_image') && $imagePath) {
            $images->delete($this->toRelativeStoragePath($imagePath));
            $imagePath = null;
        }

        if ($request->hasFile('image')) {
            if ($imagePath) {
                $images->delete($this->toRelativeStoragePath($imagePath));
            }
            $stored = $images->storeOptimizedImage($request->file('image'), 'pages', maxWidth: 1600);
            $imagePath = Storage::url($stored);
        }

        $previousSlideImages = collect($hero->content['slides'] ?? [])
            ->pluck('image')
            ->filter()
            ->values();

        $slides = [];
        foreach (($validated['slides'] ?? []) as $index => $slide) {
            $slideImage = $slide['image'] ?? null;
            $layout = ($slide['layout'] ?? 'cutout') === 'cover' ? 'cover' : 'cutout';

            if ($request->hasFile("slide_images.{$index}")) {
                if ($slideImage) {
                    $images->delete($this->toRelativeStoragePath($slideImage));
                }
                $uploadedSlide = $request->file("slide_images.{$index}");
                $storedSlide = $images->storeOptimizedImage($uploadedSlide, 'hero-slides', maxWidth: 1600);
                $slideImage = Storage::url($storedSlide);
            }

            if (! $slideImage) {
                continue;
            }

            $slides[] = [
                'title' => trim((string) ($slide['title'] ?? '')),
                'subtitle' => trim((string) ($slide['subtitle'] ?? '')),
                'layout' => $layout,
                'image' => $slideImage,
            ];
        }

        // Remove orphaned slide images that were deleted from the carousel list.
        $keptSlideImages = collect($slides)->pluck('image')->filter();
        foreach ($previousSlideImages->diff($keptSlideImages) as $orphanPath) {
            $images->delete($this->toRelativeStoragePath((string) $orphanPath));
        }

        $highlights = collect($validated['highlights'] ?? [])
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->all();

        $hero->fill([
            'title' => $validated['title'],
            'content' => [
                'arabic_title' => trim((string) ($validated['arabic_title'] ?? '')),
                'subtitle' => $validated['subtitle'] ?? '',
                'cta_label' => $validated['cta_label'],
                'highlights' => $highlights,
                'slides' => $slides,
            ],
            'image' => $imagePath,
        ])->save();

        return back()->with('success', 'Konten Hero berhasil diperbarui.');
    }

    public function updateProfile(Request $request, ImageService $images): RedirectResponse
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

        $profil = Page::query()->firstOrNew(['key' => 'profil']);
        $imagePath = $profil->image;

        if ($request->boolean('remove_image') && $imagePath) {
            $images->delete($this->toRelativeStoragePath($imagePath));
            $imagePath = null;
        }

        if ($request->hasFile('image')) {
            if ($imagePath) {
                $images->delete($this->toRelativeStoragePath($imagePath));
            }
            $stored = $images->storeOptimizedImage($request->file('image'), 'pages', maxWidth: 1600);
            $imagePath = Storage::url($stored);
        }

        $caretakers = [];
        foreach (($validated['caretakers'] ?? []) as $index => $caretaker) {
            $photo = $caretaker['photo'] ?? null;
            if ($request->hasFile("caretaker_photos.{$index}")) {
                if ($photo) {
                    $images->delete($this->toRelativeStoragePath($photo));
                }
                $storedPhoto = $images->storeOptimizedImage($request->file("caretaker_photos.{$index}"), 'caretakers', maxWidth: 800);
                $photo = Storage::url($storedPhoto);
            }

            $caretakers[] = [
                'name' => trim((string) $caretaker['name']),
                'role' => trim((string) ($caretaker['role'] ?? '')),
                'bio' => trim((string) ($caretaker['bio'] ?? '')),
                'photo' => $photo ?: null,
            ];
        }

        $missions = collect($validated['missions'] ?? [])
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->all();

        $profil->fill([
            'title' => $validated['title'],
            'content' => [
                'history' => $validated['history'] ?? '',
                'vision' => $validated['vision'] ?? '',
                'missions' => $missions,
                'caretakers' => $caretakers,
                'legality' => $validated['legality'] ?? '',
            ],
            'image' => $imagePath,
        ])->save();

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

        $slides = collect($validated['slides'])
            ->map(fn (array $slide) => [
                'kicker' => trim((string) ($slide['kicker'] ?? '')),
                'title' => trim((string) $slide['title']),
                'description' => trim((string) ($slide['description'] ?? '')),
                'cta' => trim((string) $slide['cta']),
                'href' => trim((string) $slide['href']),
                'theme' => $slide['theme'],
            ])
            ->values()
            ->all();

        $portal = Page::query()->firstOrNew(['key' => 'portal']);
        $portal->fill([
            'title' => 'Slider Layanan Utama',
            'content' => [
                'slides' => $slides,
            ],
        ])->save();

        return back()->with('success', 'Slider Layanan Utama berhasil diperbarui.');
    }

    private function toRelativeStoragePath(string $urlOrPath): string
    {
        return str_starts_with($urlOrPath, '/storage/')
            ? substr($urlOrPath, strlen('/storage/'))
            : ltrim($urlOrPath, '/');
    }
}
