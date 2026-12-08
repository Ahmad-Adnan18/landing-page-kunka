<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\Setting;
use App\Services\Ai\OpenAiCompatibleClient;
use App\Services\ImageService;
use App\Support\SafeExternalUrl;
use App\Support\ValidationRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Superadmin management of global site settings, WhatsApp numbers, maps, analytics IDs, and BYOK AI settings.
 */
class SettingController extends Controller
{
    private const TEXT_KEYS = [
        'site_name',
        'site_tagline',
        'wa_psb_number',
        'wa_psb_message',
        'address',
        'maps_embed_url',
        'maps_link_url',
        'instagram_url',
        'youtube_url',
        'facebook_url',
        'umami_website_id',
        'umami_script_url',
        'ga4_measurement_id',
    ];

    public function edit(Request $request): Response
    {
        $all = Setting::allKeyed();

        $settings = [];
        foreach (self::TEXT_KEYS as $key) {
            $settings[$key] = $all[$key] ?? '';
        }
        $settings['site_logo'] = $all['site_logo'] ?? '/images/logo-kun-karima.png';

        return Inertia::render('admin/Settings', [
            'settings' => $settings,
            'aiSetting' => AiSetting::current()->toSafeClientArray(),
            'aiPresets' => AiSetting::presets(),
            'mcpSetting' => [
                'enabled' => ($all['mcp_enabled'] ?? '1') === '1',
                'endpoint' => rtrim($request->getSchemeAndHttpHost(), '/').'/mcp/kunka',
                'tokens' => McpGuideController::activeTokensFor(),
            ],
        ]);
    }

    public function update(Request $request, ImageService $images): RedirectResponse
    {
        $validated = $request->validate(
            [
                'site_name' => ['required', 'string', 'max:120'],
                'site_tagline' => ['nullable', 'string', 'max:200'],
                'site_logo' => ValidationRules::imageUpload(),
                'wa_psb_number' => ValidationRules::whatsappNumber(required: true),
                'wa_psb_message' => ['nullable', 'string', 'max:500'],
                'address' => ['nullable', 'string', 'max:500'],
                'maps_embed_url' => ValidationRules::httpsUrl(max:1000),
                'maps_link_url' => ValidationRules::httpsUrl(max:500),
                'instagram_url' => ValidationRules::httpsUrl(),
                'youtube_url' => ValidationRules::httpsUrl(),
                'facebook_url' => ValidationRules::httpsUrl(),
                'umami_website_id' => ['nullable', 'string', 'max:100'],
                'umami_script_url' => ValidationRules::httpsUrl(),
                'ga4_measurement_id' => ['nullable', 'string', 'max:40'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        foreach (self::TEXT_KEYS as $key) {
            Setting::setValue($key, $validated[$key] ?? '');
        }

        if ($request->hasFile('site_logo')) {
            $oldLogo = Setting::getValue('site_logo');
            if ($oldLogo && str_starts_with($oldLogo, '/storage/')) {
                $images->deleteByUrl($oldLogo);
            }
            $logoPath = $images->storeAsWebp($request->file('site_logo'), 'branding', maxWidth: 600);
            Setting::setValue('site_logo', Storage::url($logoPath));
        }

        return back()->with('success', 'Pengaturan situs berhasil disimpan.');
    }

    public function updateAi(Request $request): RedirectResponse
    {
        $presets = AiSetting::presets();

        $validated = $request->validate(
            [
                'is_enabled' => ['required', 'boolean'],
                'provider_preset' => ['required', Rule::in(array_keys($presets))],
                'base_url' => [
                    'required',
                    'string',
                    'max:300',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $err = SafeExternalUrl::validateHttpsEndpoint((string) $value);
                        if ($err !== null) {
                            $fail($err);
                        }
                    },
                ],
                'model' => ['required', 'string', 'max:120'],
                'max_tokens' => ['required', 'integer', 'min:256', 'max:4096'],
                'api_key' => ['nullable', 'string', 'max:400'],
                'clear_api_key' => ['boolean'],
            ],
            ValidationRules::messages(),
            [
                ...ValidationRules::attributes(),
                'base_url' => 'Base URL API',
                'model' => 'nama model',
                'api_key' => 'API Key',
            ],
        );

        $ai = AiSetting::current();
        $newKey = trim((string) ($validated['api_key'] ?? ''));

        if ($request->boolean('clear_api_key')) {
            $ai->clearApiKey();
        } elseif ($newKey !== '') {
            $ai->setPlainApiKey($newKey);
        }

        if ((bool) $validated['is_enabled'] && blank($ai->api_key_encrypted)) {
            return back()->withErrors([
                'api_key' => 'Masukkan API Key terlebih dahulu sebelum mengaktifkan Asisten AI.',
            ]);
        }

        $ai->fill([
            'is_enabled' => (bool) $validated['is_enabled'],
            'provider_preset' => (string) $validated['provider_preset'],
            'base_url' => rtrim(trim((string) $validated['base_url']), '/'),
            'model' => trim((string) $validated['model']),
            'max_tokens' => (int) $validated['max_tokens'],
            'updated_by' => $request->user()?->id,
        ])->save();

        return back()->with('success', 'Pengaturan Asisten Konten AI berhasil disimpan.');
    }

    public function testAi(Request $request, OpenAiCompatibleClient $client): JsonResponse
    {
        $validated = $request->validate(
            [
                'base_url' => [
                    'required',
                    'string',
                    'max:300',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $err = SafeExternalUrl::validateHttpsEndpoint((string) $value);
                        if ($err !== null) {
                            $fail($err);
                        }
                    },
                ],
                'model' => ['required', 'string', 'max:120'],
                'api_key' => ['nullable', 'string', 'max:400'],
            ],
            ValidationRules::messages(),
            [
                'base_url' => 'Base URL API',
                'model' => 'nama model',
                'api_key' => 'API Key',
            ],
        );

        $ai = AiSetting::current();
        $submittedKey = trim((string) ($validated['api_key'] ?? ''));
        $effectiveKey = $submittedKey !== '' ? $submittedKey : ($ai->decryptedApiKey() ?? '');

        if ($effectiveKey === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Masukkan API Key terlebih dahulu untuk menguji koneksi.',
            ], 422);
        }

        try {
            $result = $client->testConnection(
                baseUrl: (string) $validated['base_url'],
                apiKey: $effectiveKey,
                model: (string) $validated['model'],
            );

            return response()->json([
                'ok' => true,
                'message' => "Terhubung ke {$validated['model']} ({$result['latency_ms']} ms).",
                'latency_ms' => $result['latency_ms'],
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'ok' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }
}
