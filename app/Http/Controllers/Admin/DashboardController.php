<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DonationProgram;
use App\Models\Post;
use App\Models\Program;
use App\Models\PsbPeriod;
use App\Models\Video;
use App\Services\AnalyticsService;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin dashboard showing content counts, shortcuts, and monthly analytics.
 */
class DashboardController extends Controller
{
    /**
     * Render the /admin dashboard page.
     */
    public function __invoke(AnalyticsService $analytics): Response
    {
        return Inertia::render('Dashboard', [
            'stats' => [
                'programs_count' => Program::query()->where('is_active', true)->count(),
                'published_posts_count' => Post::query()->where('status', Post::STATUS_PUBLISHED)->count(),
                'draft_posts_count' => Post::query()->where('status', Post::STATUS_DRAFT)->count(),
                'donation_programs_count' => DonationProgram::query()->where('is_active', true)->count(),
                'videos_count' => Video::query()->where('is_visible', true)->count(),
                'psb_is_open' => (bool) PsbPeriod::query()->active()->value('is_open'),
            ],
            'analytics' => $analytics->monthlySummary(),
        ]);
    }
}
