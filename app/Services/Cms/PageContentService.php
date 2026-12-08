<?php

namespace App\Services\Cms;

use App\Models\Page;
use App\Services\ImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Shared business logic for managing Hero, Portal Slider, and Profil pages.
 */
class PageContentService
{
    public function __construct(private readonly ImageService $images) {}

    /**
     * Update full Hero page content, carousel slides, and clean up orphaned slide images.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<int|string, UploadedFile>  $slideFiles
     */
    public function updateHero(
        array $validated,
        array $slideFiles = [],
        ?UploadedFile $mainImage = null,
        bool $removeImage = false,
    ): Page {
        $hero = Page::query()->firstOrNew(['key' => 'hero']);
        $imagePath = $hero->image;

        if ($removeImage && $imagePath) {
            $this->images->deleteByUrl($imagePath);
            $imagePath = null;
        }

        if ($mainImage) {
            $this->images->deleteByUrl($imagePath);
            $stored = $this->images->storeOptimizedImage($mainImage, 'pages', maxWidth: 1600);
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

            if (isset($slideFiles[$index]) && $slideFiles[$index] instanceof UploadedFile) {
                $this->images->deleteByUrl($slideImage);
                $storedSlide = $this->images->storeOptimizedImage($slideFiles[$index], 'hero-slides', maxWidth: 1600);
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

        $keptSlideImages = collect($slides)->pluck('image')->filter();
        foreach ($previousSlideImages->diff($keptSlideImages) as $orphanPath) {
            $this->images->deleteByUrl((string) $orphanPath);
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

        return $hero;
    }

    /**
     * Update non-Arabic Hero copy and highlights while keeping Arabic text and media intact.
     *
     * @param  array{title?: string, subtitle?: string, cta_label?: string, highlights?: list<string>}  $data
     */
    public function updateHeroText(array $data): Page
    {
        $hero = Page::query()->firstOrCreate(
            ['key' => 'hero'],
            ['title' => 'Pondok Pesantren Kun Karima', 'content' => []],
        );

        $content = is_array($hero->content) ? $hero->content : [];

        $highlights = array_key_exists('highlights', $data)
            ? collect($data['highlights'])->map(fn ($item) => trim((string) $item))->filter()->values()->all()
            : ($content['highlights'] ?? []);

        $hero->fill([
            'title' => isset($data['title']) ? trim((string) $data['title']) : $hero->title,
            'content' => [
                'arabic_title' => (string) ($content['arabic_title'] ?? ''),
                'subtitle' => array_key_exists('subtitle', $data) ? trim((string) $data['subtitle']) : (string) ($content['subtitle'] ?? ''),
                'cta_label' => isset($data['cta_label']) ? trim((string) $data['cta_label']) : (string) ($content['cta_label'] ?? 'Daftar Santri Baru'),
                'highlights' => $highlights,
                'slides' => $content['slides'] ?? [],
            ],
        ])->save();

        return $hero;
    }

    /**
     * Replace Portal Slider cards cleanly.
     *
     * @param  list<array{kicker?: string|null, title: string, description?: string|null, cta: string, href: string, theme: string}>  $rawSlides
     */
    public function updatePortal(array $rawSlides): Page
    {
        $slides = collect($rawSlides)
            ->map(fn (array $slide) => [
                'kicker' => trim((string) ($slide['kicker'] ?? '')),
                'title' => trim((string) $slide['title']),
                'description' => trim((string) ($slide['description'] ?? '')),
                'cta' => trim((string) $slide['cta']),
                'href' => trim((string) $slide['href']),
                'theme' => (string) $slide['theme'],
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

        return $portal;
    }

    /**
     * Update Profil page content and caretaker photos cleanly.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<int|string, UploadedFile>  $caretakerPhotos
     */
    public function updateProfile(
        array $validated,
        array $caretakerPhotos = [],
        ?UploadedFile $mainImage = null,
        bool $removeImage = false,
    ): Page {
        $profil = Page::query()->firstOrNew(['key' => 'profil']);
        $imagePath = $profil->image;

        if ($removeImage && $imagePath) {
            $this->images->deleteByUrl($imagePath);
            $imagePath = null;
        }

        if ($mainImage) {
            $this->images->deleteByUrl($imagePath);
            $stored = $this->images->storeOptimizedImage($mainImage, 'pages', maxWidth: 1600);
            $imagePath = Storage::url($stored);
        }

        $caretakers = [];
        foreach (($validated['caretakers'] ?? []) as $index => $caretaker) {
            $photo = $caretaker['photo'] ?? null;
            if (isset($caretakerPhotos[$index]) && $caretakerPhotos[$index] instanceof UploadedFile) {
                $this->images->deleteByUrl($photo);
                $storedPhoto = $this->images->storeOptimizedImage($caretakerPhotos[$index], 'caretakers', maxWidth: 800);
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

        return $profil;
    }

    /**
     * Update Profil text sections (history, vision, missions, legality) while keeping photos and caretakers intact.
     *
     * @param  array{title?: string, history?: string, vision?: string, missions?: list<string>, legality?: string}  $data
     */
    public function updateProfileText(array $data): Page
    {
        $profil = Page::query()->firstOrCreate(
            ['key' => 'profil'],
            ['title' => 'Profil Pondok Pesantren Kun Karima', 'content' => []],
        );

        $content = is_array($profil->content) ? $profil->content : [];

        $missions = array_key_exists('missions', $data)
            ? collect($data['missions'])->map(fn ($item) => trim((string) $item))->filter()->values()->all()
            : ($content['missions'] ?? []);

        $profil->fill([
            'title' => isset($data['title']) && trim((string) $data['title']) !== ''
                ? trim((string) $data['title'])
                : $profil->title,
            'content' => [
                'history' => array_key_exists('history', $data) ? trim((string) $data['history']) : (string) ($content['history'] ?? ''),
                'vision' => array_key_exists('vision', $data) ? trim((string) $data['vision']) : (string) ($content['vision'] ?? ''),
                'missions' => $missions,
                'caretakers' => $content['caretakers'] ?? [],
                'legality' => array_key_exists('legality', $data) ? trim((string) $data['legality']) : (string) ($content['legality'] ?? ''),
            ],
        ])->save();

        return $profil;
    }
}
