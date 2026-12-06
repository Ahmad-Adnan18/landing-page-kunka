<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Models\PsbPeriod;
use App\Services\ImageService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages PSB (Penerimaan Santri Baru) periods, brochures, and FAQs.
 */
class PsbController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Psb', [
            'periods' => PsbPeriod::query()->orderByDesc('is_active')->orderByDesc('id')->get(),
            'faqs' => Faq::query()->ordered()->orderBy('id')->get(),
        ]);
    }

    public function storePeriod(Request $request, ImageService $images): RedirectResponse
    {
        $validated = $this->validatePeriod($request);

        DB::transaction(function () use ($request, $validated, $images) {
            if ($validated['is_active']) {
                PsbPeriod::query()->update(['is_active' => false]);
            }

            $bannerPath = $request->hasFile('banner_image')
                ? Storage::url($images->storeAsWebp($request->file('banner_image'), 'psb-banners', maxWidth: 1600))
                : null;

            $brochurePath = $request->hasFile('brochure')
                ? Storage::url($request->file('brochure')->store('brochures', 'public'))
                : null;

            PsbPeriod::query()->create([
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

        return back()->with('success', 'Periode PSB berhasil ditambahkan.');
    }

    public function updatePeriod(Request $request, PsbPeriod $period, ImageService $images): RedirectResponse
    {
        $validated = $this->validatePeriod($request);

        DB::transaction(function () use ($request, $period, $validated, $images) {
            if ($validated['is_active']) {
                PsbPeriod::query()->where('id', '!=', $period->id)->update(['is_active' => false]);
            }

            $bannerPath = $period->banner_image;
            if ($request->boolean('remove_banner') && $bannerPath) {
                $images->delete($this->toRelativeStoragePath($bannerPath));
                $bannerPath = null;
            }
            if ($request->hasFile('banner_image')) {
                if ($bannerPath) {
                    $images->delete($this->toRelativeStoragePath($bannerPath));
                }
                $bannerPath = Storage::url($images->storeAsWebp($request->file('banner_image'), 'psb-banners', maxWidth: 1600));
            }

            $brochurePath = $period->brochure_path;
            if ($request->boolean('remove_brochure') && $brochurePath) {
                $images->delete($this->toRelativeStoragePath($brochurePath));
                $brochurePath = null;
            }
            if ($request->hasFile('brochure')) {
                if ($brochurePath) {
                    $images->delete($this->toRelativeStoragePath($brochurePath));
                }
                $brochurePath = Storage::url($request->file('brochure')->store('brochures', 'public'));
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
        });

        return back()->with('success', 'Informasi PSB berhasil diperbarui.');
    }

    public function destroyPeriod(PsbPeriod $period, ImageService $images): RedirectResponse
    {
        if ($period->banner_image) {
            $images->delete($this->toRelativeStoragePath($period->banner_image));
        }
        if ($period->brochure_path) {
            $images->delete($this->toRelativeStoragePath($period->brochure_path));
        }

        $period->delete();

        return back()->with('success', 'Periode PSB berhasil dihapus.');
    }

    public function storeFaq(Request $request): RedirectResponse
    {
        $validated = $this->validateFaq($request);
        Faq::query()->create($validated);

        return back()->with('success', 'FAQ PSB berhasil ditambahkan.');
    }

    public function updateFaq(Request $request, Faq $faq): RedirectResponse
    {
        $validated = $this->validateFaq($request);
        $faq->update($validated);

        return back()->with('success', 'FAQ PSB berhasil diperbarui.');
    }

    public function destroyFaq(Faq $faq): RedirectResponse
    {
        $faq->delete();

        return back()->with('success', 'FAQ PSB berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePeriod(Request $request): array
    {
        return $request->validate(
            [
                'year' => ['required', 'string', 'max:32'],
                'is_active' => ['required', 'boolean'],
                'is_open' => ['required', 'boolean'],
                'show_banner' => ['required', 'boolean'],
                'banner_image' => ValidationRules::imageUpload(),
                'remove_banner' => ['boolean'],
                'brochure' => ValidationRules::pdfUpload(),
                'remove_brochure' => ['boolean'],
                'schedule' => ['nullable', 'array', 'max:10'],
                'schedule.*.wave' => ['required', 'string', 'max:80'],
                'schedule.*.period' => ['required', 'string', 'max:120'],
                'schedule.*.note' => ['nullable', 'string', 'max:200'],
                'requirements' => ['nullable', 'string', 'max:5000'],
                'fees' => ['nullable', 'array', 'max:20'],
                'fees.*.item' => ['required', 'string', 'max:120'],
                'fees.*.amount' => ['required', 'string', 'max:120'],
                'flow' => ['nullable', 'string', 'max:5000'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFaq(Request $request): array
    {
        return $request->validate(
            [
                'question' => ['required', 'string', 'max:255'],
                'answer' => ['required', 'string', 'max:3000'],
                'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );
    }

    private function toRelativeStoragePath(string $urlOrPath): string
    {
        return str_starts_with($urlOrPath, '/storage/')
            ? substr($urlOrPath, strlen('/storage/'))
            : ltrim($urlOrPath, '/');
    }
}
