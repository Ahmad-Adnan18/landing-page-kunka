<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTrackTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_analytics_events_are_recorded(): void
    {
        foreach (AnalyticsEvent::ALLOWED_EVENTS as $event) {
            $this->postJson('/analytics/track', [
                'event_name' => $event,
                'target_type' => 'psb',
                'target_id' => 1,
                'page_path' => '/psb',
            ])->assertNoContent();
        }

        $this->assertDatabaseCount('analytics_events', count(AnalyticsEvent::ALLOWED_EVENTS));

        $record = AnalyticsEvent::query()->first();
        $this->assertNotNull($record?->session_hash);
        $this->assertSame(64, strlen($record->session_hash));
    }

    public function test_invalid_analytics_event_is_rejected(): void
    {
        $this->postJson('/analytics/track', [
            'event_name' => 'unknown_event',
        ])->assertStatus(422);

        $this->assertDatabaseCount('analytics_events', 0);
    }

    public function test_monthly_summary_aggregates_current_and_previous_month(): void
    {
        AnalyticsEvent::create([
            'event_name' => 'wa_click_psb',
            'session_hash' => str_repeat('a', 64),
            'created_at' => now(),
        ]);
        AnalyticsEvent::create([
            'event_name' => 'wa_click_psb',
            'session_hash' => str_repeat('b', 64),
            'created_at' => now(),
        ]);
        AnalyticsEvent::create([
            'event_name' => 'wa_click_psb',
            'session_hash' => str_repeat('a', 64),
            'created_at' => now()->subMonthNoOverflow(),
        ]);

        $summary = app(AnalyticsService::class)->monthlySummary();

        $this->assertSame(2, $summary['total_events']);
        $this->assertSame(1, $summary['previous_total_events']);

        $psbMetric = collect($summary['events'])->firstWhere('key', 'wa_click_psb');
        $this->assertSame(2, $psbMetric['count']);
        $this->assertSame(1, $psbMetric['previous_count']);
        $this->assertSame(2, $psbMetric['unique_sessions']);
    }
}
