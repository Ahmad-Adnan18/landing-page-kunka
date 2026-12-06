<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsEvent;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Captures public click and engagement events asynchronously.
 */
class AnalyticsController extends Controller
{
    /**
     * Store a single analytics event from a public interaction.
     */
    public function track(Request $request, AnalyticsService $analytics): Response
    {
        $validated = $request->validate([
            'event_name' => ['required', 'string', Rule::in(AnalyticsEvent::ALLOWED_EVENTS)],
            'target_type' => ['nullable', 'string', 'max:64'],
            'target_id' => ['nullable', 'integer', 'min:1'],
            'page_path' => ['nullable', 'string', 'max:255'],
        ]);

        $analytics->recordEvent(
            eventName: $validated['event_name'],
            request: $request,
            targetType: $validated['target_type'] ?? null,
            targetId: $validated['target_id'] ?? null,
            pagePath: $validated['page_path'] ?? null,
        );

        return response()->noContent();
    }
}
