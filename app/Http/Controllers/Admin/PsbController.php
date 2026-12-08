<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Models\PsbPeriod;
use App\Services\Cms\PsbService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages PSB (Penerimaan Santri Baru) periods, brochures, and FAQs.
 */
class PsbController extends Controller
{
    public function __construct(private readonly PsbService $psbService) {}

    public function index(): Response
    {
        return Inertia::render('admin/Psb', [
            'periods' => PsbPeriod::query()->orderByDesc('is_active')->orderByDesc('id')->get(),
            'faqs' => Faq::query()->ordered()->orderBy('id')->get(),
        ]);
    }

    public function storePeriod(Request $request): RedirectResponse
    {
        $this->psbService->createPeriod(
            $this->validatePeriod($request),
            $request->file('banner_image'),
            $request->file('brochure'),
        );

        return back()->with('success', 'Periode PSB berhasil ditambahkan.');
    }

    public function updatePeriod(Request $request, PsbPeriod $period): RedirectResponse
    {
        $this->psbService->updatePeriod(
            $period,
            $this->validatePeriod($request),
            $request->file('banner_image'),
            $request->boolean('remove_banner'),
            $request->file('brochure'),
            $request->boolean('remove_brochure'),
        );

        return back()->with('success', 'Informasi PSB berhasil diperbarui.');
    }

    public function destroyPeriod(PsbPeriod $period): RedirectResponse
    {
        $this->psbService->deletePeriod($period);

        return back()->with('success', 'Periode PSB berhasil dihapus.');
    }

    public function storeFaq(Request $request): RedirectResponse
    {
        $this->psbService->createFaq($this->validateFaq($request));

        return back()->with('success', 'FAQ PSB berhasil ditambahkan.');
    }

    public function updateFaq(Request $request, Faq $faq): RedirectResponse
    {
        $this->psbService->updateFaq($faq, $this->validateFaq($request));

        return back()->with('success', 'FAQ PSB berhasil diperbarui.');
    }

    public function destroyFaq(Faq $faq): RedirectResponse
    {
        $this->psbService->deleteFaq($faq);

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
}
