<?php

namespace App\Services;

use App\Models\AnalyticsEvent;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Records lightweight privacy-friendly engagement events and aggregates monthly metrics.
 */
class AnalyticsService
{
    public const EVENT_LABELS = [
        'wa_click_psb' => 'Klik WhatsApp PSB',
        'wa_click_donasi' => 'Klik WhatsApp Donasi',
        'donation_web_click' => 'Klik Web Donasi',
        'brochure_download' => 'Unduh Brosur PSB',
        'video_play' => 'Putar Video',
        'post_share_wa' => 'Bagikan Berita ke WA',
    ];

    /**
     * Record a validated public engagement event without storing raw PII.
     */
    public function recordEvent(
        string $eventName,
        Request $request,
        ?string $targetType = null,
        ?int $targetId = null,
        ?string $pagePath = null,
    ): AnalyticsEvent {
        $dailySalt = now()->format('Y-m-d').'|'.config('app.key');
        $fingerprint = ($request->ip() ?? 'unknown').'|'.substr((string) $request->userAgent(), 0, 200);
        $sessionHash = hash_hmac('sha256', $fingerprint, $dailySalt);

        $normalizedPath = $pagePath
            ? '/'.ltrim(substr(parse_url($pagePath, PHP_URL_PATH) ?: $pagePath, 0, 250), '/')
            : null;

        $referrer = $request->headers->get('referer');

        return AnalyticsEvent::create([
            'event_name' => $eventName,
            'target_type' => $targetType ? substr($targetType, 0, 64) : null,
            'target_id' => $targetId,
            'page_path' => $normalizedPath,
            'referrer' => $referrer ? substr($referrer, 0, 255) : null,
            'session_hash' => $sessionHash,
            'created_at' => now(),
        ]);
    }

    /**
     * Build monthly summary and comparison against the previous month for /admin dashboard.
     *
     * @return array{
     *     month_label: string,
     *     total_events: int,
     *     previous_total_events: int,
     *     events: array<int, array{key: string, label: string, count: int, previous_count: int, unique_sessions: int}>,
     *     daily_series: array<int, array{date: string, total: int}>,
     * }
     */
    public function monthlySummary(?Carbon $month = null): array
    {
        $target = ($month ?? now())->copy();
        $start = $target->copy()->startOfMonth();
        $end = $target->copy()->endOfMonth();

        $prevStart = $target->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd = $target->copy()->subMonthNoOverflow()->endOfMonth();

        $currentCounts = AnalyticsEvent::query()
            ->select('event_name', DB::raw('COUNT(*) as total'), DB::raw('COUNT(DISTINCT session_hash) as unique_sessions'))
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('event_name')
            ->get()
            ->keyBy('event_name');

        $previousCounts = AnalyticsEvent::query()
            ->select('event_name', DB::raw('COUNT(*) as total'))
            ->whereBetween('created_at', [$prevStart, $prevEnd])
            ->groupBy('event_name')
            ->pluck('total', 'event_name');

        $events = [];
        $totalEvents = 0;
        $previousTotalEvents = 0;

        foreach (self::EVENT_LABELS as $key => $label) {
            $row = $currentCounts->get($key);
            $count = $row ? (int) $row->total : 0;
            $unique = $row ? (int) $row->unique_sessions : 0;
            $prevCount = (int) ($previousCounts[$key] ?? 0);

            $totalEvents += $count;
            $previousTotalEvents += $prevCount;

            $events[] = [
                'key' => $key,
                'label' => $label,
                'count' => $count,
                'previous_count' => $prevCount,
                'unique_sessions' => $unique,
            ];
        }

        $dailyRows = AnalyticsEvent::query()
            ->select(DB::raw('DATE(created_at) as day'), DB::raw('COUNT(*) as total'))
            ->whereBetween('created_at', [$start, $end])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('day')
            ->pluck('total', 'day');

        $dailySeries = [];
        $cursor = $start->copy();
        $limitDate = $target->isSameMonth(now()) ? now()->endOfDay() : $end;

        while ($cursor->lte($limitDate)) {
            $dayKey = $cursor->toDateString();
            $dailySeries[] = [
                'date' => $dayKey,
                'total' => (int) ($dailyRows[$dayKey] ?? 0),
            ];
            $cursor->addDay();
        }

        return [
            'month_label' => $target->translatedFormat('F Y'),
            'total_events' => $totalEvents,
            'previous_total_events' => $previousTotalEvents,
            'events' => $events,
            'daily_series' => $dailySeries,
        ];
    }
}
