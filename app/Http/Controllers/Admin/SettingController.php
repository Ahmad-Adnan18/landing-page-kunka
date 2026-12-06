<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\ImageService;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Superadmin management of global site settings, WhatsApp numbers, maps, and analytics IDs.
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

    public function edit(): Response
    {
        $all = Setting::allKeyed();

        $settings = [];
        foreach (self::TEXT_KEYS as $key) {
            $settings[$key] = $all[$key] ?? '';
        }
        $settings['site_logo'] = $all['site_logo'] ?? '/images/logo-kun-karima.png';

        return Inertia::render('admin/Settings', [
            'settings' => $settings,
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
                $images->delete(str_replace('/storage/', '', $oldLogo));
            }
            $logoPath = $images->storeAsWebp($request->file('site_logo'), 'branding', maxWidth: 600);
            Setting::setValue('site_logo', Storage::url($logoPath));
        }

        return back()->with('success', 'Pengaturan situs berhasil disimpan.');
    }
}
