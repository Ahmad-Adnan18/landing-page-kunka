<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Services\Ai\AssistantOrchestrator;
use App\Support\AdminPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Provides the beginner-friendly AI Content Assistant workspace inside /admin.
 */
class AssistantController extends Controller
{
    public function __construct(private readonly AssistantOrchestrator $orchestrator) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $isSuperadmin = $user->hasRole('superadmin');

        $allowedModules = collect(AdminPermissions::labels())
            ->filter(fn (string $label, string $perm) => $perm !== AdminPermissions::MANAGE_DONATIONS && ($isSuperadmin || $user->can($perm)))
            ->values()
            ->all();

        abort_if(count($allowedModules) === 0, 403, 'Akun Anda tidak memiliki akses modul konten untuk Asisten AI.');

        $setting = AiSetting::current();

        return Inertia::render('admin/Assistant', [
            'aiReady' => AiSetting::isReady(),
            'providerModel' => $setting->model ?: '',
            'isSuperadmin' => $isSuperadmin,
            'allowedModules' => $allowedModules,
            'permissions' => $isSuperadmin ? AdminPermissions::keys() : $user->getAllPermissions()->pluck('name')->values()->all(),
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'attached_media_url' => ['nullable', 'string', 'max:500'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:2000'],
        ]);

        try {
            $result = $this->orchestrator->handleChat(
                user: $request->user(),
                message: (string) $validated['message'],
                history: $validated['history'] ?? [],
                attachedMediaUrl: $validated['attached_media_url'] ?? null,
            );

            return response()->json([
                'ok' => true,
                'reply' => $result['reply'],
                'proposals' => $result['proposals'],
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'ok' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function apply(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'proposal_id' => ['required', 'uuid'],
        ]);

        $outcome = $this->orchestrator->applyProposal($request->user(), (string) $validated['proposal_id']);

        return response()->json([
            'ok' => true,
            'message' => $outcome['message'],
            'redirect_url' => $outcome['redirect_url'],
        ]);
    }

    public function discard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'proposal_id' => ['required', 'uuid'],
        ]);

        $this->orchestrator->discardProposal($request->user(), (string) $validated['proposal_id']);

        return response()->json([
            'ok' => true,
        ]);
    }
}
