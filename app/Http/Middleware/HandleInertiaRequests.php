<?php

namespace App\Http\Middleware;

use App\Models\AiSetting;
use App\Models\Setting;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $user = $request->user();
        $settings = Setting::allKeyed();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'roles' => $user->getRoleNames()->values()->all(),
                    'permissions' => $user->hasRole('superadmin')
                        ? AdminPermissions::keys()
                        : $user->getAllPermissions()->pluck('name')->values()->all(),
                ] : null,
            ],
            'site' => [
                'name' => $settings['site_name'] ?? 'Pondok Pesantren Kun Karima',
                'logo' => $settings['site_logo'] ?? '/images/logo-kun-karima.png',
                'wa_psb_number' => $settings['wa_psb_number'] ?? null,
                'wa_psb_message' => $settings['wa_psb_message'] ?? null,
                'umami_website_id' => $settings['umami_website_id'] ?? null,
                'umami_script_url' => $settings['umami_script_url'] ?? null,
                'ga4_measurement_id' => $settings['ga4_measurement_id'] ?? null,
            ],
            'aiAssistantEnabled' => fn () => $user ? AiSetting::isReady() : false,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'ziggy' => fn () => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
        ];
    }
}
