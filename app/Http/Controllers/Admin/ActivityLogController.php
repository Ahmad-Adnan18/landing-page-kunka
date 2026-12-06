<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * Superadmin read-only viewer for Spatie activity logs.
 */
class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $logName = $request->string('log_name')->toString();
        $search = $request->string('search')->toString();

        $logs = Activity::query()
            ->with('causer:id,name,email')
            ->when($logName !== '', fn ($q) => $q->where('log_name', $logName))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('description', 'like', "%{$search}%")
                        ->orWhere('subject_type', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Activity $log) => [
                'id' => $log->id,
                'log_name' => $log->log_name,
                'event' => $log->event,
                'description' => $log->description,
                'subject_type' => $log->subject_type ? class_basename($log->subject_type) : null,
                'subject_id' => $log->subject_id,
                'causer' => $log->causer ? [
                    'name' => $log->causer->name,
                    'email' => $log->causer->email,
                ] : null,
                'properties' => $log->properties?->toArray() ?? [],
                'created_at' => $log->created_at?->format('d M Y H:i'),
            ]);

        $logNames = Activity::query()
            ->select('log_name')
            ->distinct()
            ->whereNotNull('log_name')
            ->orderBy('log_name')
            ->pluck('log_name');

        return Inertia::render('admin/Logs', [
            'logs' => $logs,
            'logNames' => $logNames,
            'filters' => [
                'log_name' => $logName,
                'search' => $search,
            ],
        ]);
    }
}
