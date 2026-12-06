<?php

namespace App\Services;

use App\Models\Page;
use App\Models\PsbPeriod;
use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * Provides normalized public settings, WhatsApp links, and active PSB info.
 */
class PublicSiteService
{
    /**
     * Build public site configuration safe to expose to visitors.
     *
     * @return array<string, mixed>
     */
    public function siteInfo(): array
    {
        $all = Setting::allKeyed();

        $waNumber = $all['wa_psb_number'] ?? '';
        $waMessage = $all['wa_psb_message'] ?? 'Assalamualaikum, saya ingin bertanya tentang Pondok Pesantren Kun Karima.';

        return [
            'name' => $all['site_name'] ?? 'Pondok Pesantren Kun Karima',
            'tagline' => $all['site_tagline'] ?? 'Membentuk Generasi Qurani, Berakhlak Mulia, dan Mandiri',
            'logo' => $all['site_logo'] ?? '/images/logo-kun-karima.png',
            'wa_psb_number' => $waNumber,
            'wa_psb_message' => $waMessage,
            'wa_psb_url' => $this->buildWhatsappUrl($waNumber, $waMessage),
            'address' => $all['address'] ?? '',
            'maps_embed_url' => $all['maps_embed_url'] ?? '',
            'maps_link_url' => $all['maps_link_url'] ?? '',
            'instagram_url' => $all['instagram_url'] ?? '',
            'youtube_url' => $all['youtube_url'] ?? '',
            'facebook_url' => $all['facebook_url'] ?? '',
        ];
    }

    /**
     * Format a wa.me URL from a 62-prefixed phone number and message.
     */
    public function buildWhatsappUrl(?string $number, ?string $message = null): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if ($digits === '') {
            return null;
        }

        $base = "https://wa.me/{$digits}";
        $trimmedMessage = trim((string) $message);

        return $trimmedMessage !== ''
            ? $base.'?text='.rawurlencode($trimmedMessage)
            : $base;
    }

    /**
     * Retrieve the currently active PSB period.
     */
    public function activePsbPeriod(): ?PsbPeriod
    {
        return PsbPeriod::query()->active()->first();
    }

    /**
     * Build SEO metadata array for both Inertia props and Blade Open Graph tags.
     *
     * @return array{title: string, description: string, image: string, url: string, type: string}
     */
    public function buildSeo(
        string $title,
        ?string $description = null,
        ?string $image = null,
        string $type = 'website',
    ): array {
        $siteName = Setting::getValue('site_name', 'Pondok Pesantren Kun Karima') ?: 'Pondok Pesantren Kun Karima';
        $fallbackDesc = Setting::getValue('site_tagline', 'Website resmi Pondok Pesantren Kun Karima.') ?: 'Website resmi Pondok Pesantren Kun Karima.';
        $resolvedImage = $image ?: (Setting::getValue('site_logo', '/images/logo-kun-karima.png') ?: '/images/logo-kun-karima.png');

        if (! str_starts_with($resolvedImage, 'http://') && ! str_starts_with($resolvedImage, 'https://')) {
            $resolvedImage = url($resolvedImage);
        }

        return [
            'title' => str_contains($title, $siteName) ? $title : "{$title} - {$siteName}",
            'description' => Str::limit(trim(strip_tags((string) ($description ?: $fallbackDesc))), 160),
            'image' => $resolvedImage,
            'url' => url()->current(),
            'type' => $type,
        ];
    }

    /**
     * Build the default 3-card Portal Slider items synced with PSB and Programs.
     *
     * @param  list<string>  $programLevels
     * @return list<array{kicker: string, title: string, description: string, cta: string, href: string, theme: string}>
     */
    public function defaultPortalSlides(?PsbPeriod $psb = null, array $programLevels = []): array
    {
        $psbKicker = $psb?->is_open
            ? "Gelombang Aktif {$psb->year}"
            : 'Informasi Pendaftaran Resmi';

        $programDesc = count($programLevels) > 0
            ? 'Mencakup jenjang '.implode(', ', $programLevels).' beserta rutinitas asrama 24 jam.'
            : 'Pendidikan terpadu antara kurikulum formal, kajian kitab, tahfiz, dan pembinaan akhlak.';

        return [
            [
                'kicker' => $psbKicker,
                'title' => 'Pendaftaran Santri Baru',
                'description' => 'Jadwal gelombang penerimaan, syarat berkas, rincian biaya, serta unduh brosur resmi Kun Karima.',
                'cta' => 'Daftar Sekarang',
                'href' => '/psb',
                'theme' => 'maroon',
            ],
            [
                'kicker' => 'Kurikulum & Pembinaan Adab',
                'title' => 'Program & Jadwal Harian',
                'description' => $programDesc,
                'cta' => 'Lihat Program',
                'href' => '/program',
                'theme' => 'cream',
            ],
            [
                'kicker' => 'Wakaf, Infak & Pengembangan Pondok',
                'title' => 'Kanal Donasi Resmi',
                'description' => 'Salurkan amanah wakaf pembangunan dan dukungan pendidikan santri secara transparan.',
                'cta' => 'Buka Kanal Donasi',
                'href' => '/donasi',
                'theme' => 'emerald',
            ],
        ];
    }

    /**
     * Resolve saved Portal Slider items or fall back to generated defaults.
     *
     * @param  list<string>  $programLevels
     * @return list<array{kicker: string, title: string, description: string, cta: string, href: string, theme: string}>
     */
    public function portalSlides(?Page $portalPage = null, ?PsbPeriod $psb = null, array $programLevels = []): array
    {
        $saved = $portalPage?->content['slides'] ?? null;
        if (! is_array($saved) || count($saved) === 0) {
            return $this->defaultPortalSlides($psb, $programLevels);
        }

        $allowedThemes = ['maroon', 'cream', 'emerald', 'gold'];
        $normalized = [];

        foreach ($saved as $item) {
            if (! is_array($item)) {
                continue;
            }
            $title = trim((string) ($item['title'] ?? ''));
            $cta = trim((string) ($item['cta'] ?? ''));
            $href = trim((string) ($item['href'] ?? ''));
            if ($title === '' || $cta === '' || $href === '') {
                continue;
            }

            $theme = in_array($item['theme'] ?? '', $allowedThemes, true) ? (string) $item['theme'] : 'maroon';
            $normalized[] = [
                'kicker' => trim((string) ($item['kicker'] ?? '')),
                'title' => $title,
                'description' => trim((string) ($item['description'] ?? '')),
                'cta' => $cta,
                'href' => $href,
                'theme' => $theme,
            ];
        }

        return count($normalized) > 0
            ? $normalized
            : $this->defaultPortalSlides($psb, $programLevels);
    }
}
