<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DonationProgram;
use App\Services\ImageService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages donation/waqf programs with strict Superadmin protection on destination links & numbers.
 */
class DonationProgramController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/Donations', [
            'donations' => DonationProgram::query()->orderBy('sort_order')->orderBy('id')->get(),
            'canManageTargets' => $request->user()->hasRole('superadmin'),
        ]);
    }

    public function store(Request $request, ImageService $images): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403, 'Hanya superadmin yang dapat menambah program dan tautan donasi.');

        $validated = $this->validateFull($request);

        $imagePath = $request->hasFile('image')
            ? Storage::url($images->storeAsWebp($request->file('image'), 'donations', maxWidth: 1200))
            : null;

        DonationProgram::query()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? '',
            'image' => $imagePath,
            'target_type' => $validated['target_type'],
            'target_url' => $validated['target_type'] === DonationProgram::TARGET_WEB ? ($validated['target_url'] ?? null) : null,
            'wa_number' => $validated['target_type'] === DonationProgram::TARGET_WHATSAPP ? ($validated['wa_number'] ?? null) : null,
            'wa_message' => $validated['wa_message'] ?? null,
            'is_active' => (bool) $validated['is_active'],
            'sort_order' => (int) $validated['sort_order'],
        ]);

        return back()->with('success', 'Program donasi berhasil ditambahkan.');
    }

    public function update(Request $request, DonationProgram $donation, ImageService $images): RedirectResponse
    {
        $isSuperadmin = $request->user()->hasRole('superadmin');

        if (! $isSuperadmin) {
            $sensitiveChanged =
                ($request->has('target_type') && $request->input('target_type') !== $donation->target_type)
                || ($request->has('target_url') && (string) $request->input('target_url') !== (string) $donation->target_url)
                || ($request->has('wa_number') && (string) $request->input('wa_number') !== (string) $donation->wa_number)
                || ($request->has('wa_message') && (string) $request->input('wa_message') !== (string) $donation->wa_message);

            abort_if($sensitiveChanged, 403, 'Editor tidak berwenang mengubah tautan web atau nomor WhatsApp donasi.');

            $validated = $request->validate(
                [
                    'title' => ['required', 'string', 'max:150'],
                    'description' => ['nullable', 'string', 'max:3000'],
                    'image' => ValidationRules::imageUpload(),
                    'remove_image' => ['boolean'],
                    'is_active' => ['required', 'boolean'],
                    'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
                ],
                ValidationRules::messages(),
                ValidationRules::attributes(),
            );
        } else {
            $validated = $this->validateFull($request);
        }

        $imagePath = $donation->image;
        if ($request->boolean('remove_image') && $imagePath) {
            $images->delete($this->toRelativeStoragePath($imagePath));
            $imagePath = null;
        }
        if ($request->hasFile('image')) {
            if ($imagePath) {
                $images->delete($this->toRelativeStoragePath($imagePath));
            }
            $imagePath = Storage::url($images->storeAsWebp($request->file('image'), 'donations', maxWidth: 1200));
        }

        $payload = [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? '',
            'image' => $imagePath,
            'is_active' => (bool) $validated['is_active'],
            'sort_order' => (int) $validated['sort_order'],
        ];

        if ($isSuperadmin) {
            $payload['target_type'] = $validated['target_type'];
            $payload['target_url'] = $validated['target_type'] === DonationProgram::TARGET_WEB ? ($validated['target_url'] ?? null) : null;
            $payload['wa_number'] = $validated['target_type'] === DonationProgram::TARGET_WHATSAPP ? ($validated['wa_number'] ?? null) : null;
            $payload['wa_message'] = $validated['wa_message'] ?? null;
        }

        $donation->update($payload);

        return back()->with('success', 'Program donasi berhasil diperbarui.');
    }

    public function destroy(Request $request, DonationProgram $donation, ImageService $images): RedirectResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403, 'Hanya superadmin yang dapat menghapus program donasi.');

        if ($donation->image) {
            $images->delete($this->toRelativeStoragePath($donation->image));
        }

        $donation->delete();

        return back()->with('success', 'Program donasi berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFull(Request $request): array
    {
        $targetType = $request->input('target_type', DonationProgram::TARGET_WHATSAPP);

        return $request->validate(
            [
                'title' => ['required', 'string', 'max:150'],
                'description' => ['nullable', 'string', 'max:3000'],
                'image' => ValidationRules::imageUpload(),
                'remove_image' => ['boolean'],
                'target_type' => ['required', Rule::in([DonationProgram::TARGET_WEB, DonationProgram::TARGET_WHATSAPP])],
                'target_url' => ValidationRules::httpsUrl(required: $targetType === DonationProgram::TARGET_WEB),
                'wa_number' => ValidationRules::whatsappNumber(required: $targetType === DonationProgram::TARGET_WHATSAPP),
                'wa_message' => ['nullable', 'string', 'max:500'],
                'is_active' => ['required', 'boolean'],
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
