<?php

namespace App\Services\Cms;

use App\Models\Faq;
use App\Models\PsbPeriod;
use App\Services\ImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Shared business logic for PSB admission periods and FAQs.
 */
class PsbService
{
    public function __construct(private readonly ImageService $images) {}

    /**
     * Create a PSB period while ensuring only one active period exists at a time.
     *
     * @param  array<string, mixed>  $validated
     */
    public function createPeriod(
        array $validated,
        ?UploadedFile $banner = null,
        ?UploadedFile $brochure = null,
    ): PsbPeriod {
        return DB::transaction(function () use ($validated, $banner, $brochure) {
            if (! empty($validated['is_active'])) {
                PsbPeriod::query()->update(['is_active' => false]);
            }

            $bannerPath = $banner
                ? Storage::url($this->images->storeAsWebp($banner, 'psb-banners', maxWidth: 1600))
                : null;

            $brochurePath = $brochure
                ? Storage::url($brochure->store('brochures', 'public'))
                : null;

            return PsbPeriod::query()->create([
                'year' => $validated['year'],
                'is_active' => (bool) $validated['is_active'],
                'is_open' => (bool) $validated['is_open'],
                'show_banner' => (bool) $validated['show_banner'],
                'banner_image' => $bannerPath,
                'schedule' => $validated['schedule'] ?? [],
                'requirements' => $validated['requirements'] ?? '',
                'fees' => $validated['fees'] ?? [],
                'flow' => $validated['flow'] ?? '',
                'brochure_path' => $brochurePath,
            ]);
        });
    }

    /**
     * Update a PSB period, clean replaced files, and keep single-active invariant.
     *
     * @param  array<string, mixed>  $validated
     */
    public function updatePeriod(
        PsbPeriod $period,
        array $validated,
        ?UploadedFile $banner = null,
        bool $removeBanner = false,
        ?UploadedFile $brochure = null,
        bool $removeBrochure = false,
    ): PsbPeriod {
        return DB::transaction(function () use ($period, $validated, $banner, $removeBanner, $brochure, $removeBrochure) {
            if (! empty($validated['is_active'])) {
                PsbPeriod::query()->where('id', '!=', $period->id)->update(['is_active' => false]);
            }

            $bannerPath = $period->banner_image;
            if ($removeBanner && $bannerPath) {
                $this->images->deleteByUrl($bannerPath);
                $bannerPath = null;
            }
            if ($banner) {
                $this->images->deleteByUrl($bannerPath);
                $bannerPath = Storage::url($this->images->storeAsWebp($banner, 'psb-banners', maxWidth: 1600));
            }

            $brochurePath = $period->brochure_path;
            if ($removeBrochure && $brochurePath) {
                $this->images->deleteByUrl($brochurePath);
                $brochurePath = null;
            }
            if ($brochure) {
                $this->images->deleteByUrl($brochurePath);
                $brochurePath = Storage::url($brochure->store('brochures', 'public'));
            }

            $period->update([
                'year' => $validated['year'],
                'is_active' => (bool) $validated['is_active'],
                'is_open' => (bool) $validated['is_open'],
                'show_banner' => (bool) $validated['show_banner'],
                'banner_image' => $bannerPath,
                'schedule' => $validated['schedule'] ?? [],
                'requirements' => $validated['requirements'] ?? '',
                'fees' => $validated['fees'] ?? [],
                'flow' => $validated['flow'] ?? '',
                'brochure_path' => $brochurePath,
            ]);

            return $period->fresh() ?? $period;
        });
    }

    public function deletePeriod(PsbPeriod $period): void
    {
        $this->images->deleteByUrl($period->banner_image);
        $this->images->deleteByUrl($period->brochure_path);
        $period->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createFaq(array $data): Faq
    {
        return Faq::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateFaq(Faq $faq, array $data): Faq
    {
        $faq->update($data);

        return $faq->fresh() ?? $faq;
    }

    public function deleteFaq(Faq $faq): void
    {
        $faq->delete();
    }
}
