<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiChatMessage;
use App\Models\AiChatThread;
use App\Models\AiSetting;
use App\Services\Ai\AssistantOrchestrator;
use App\Services\Cms\DocxImportService;
use App\Support\AdminPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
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

        abort_unless(
            $isSuperadmin || $user->can(AdminPermissions::USE_AI_ASSISTANT),
            403,
            'Akun Anda tidak memiliki akses ke menu Asisten Konten AI.',
        );

        $allowedModules = collect(AdminPermissions::labels())
            ->filter(fn (string $label, string $perm) => ! in_array($perm, [
                AdminPermissions::MANAGE_DONATIONS,
                AdminPermissions::USE_AI_ASSISTANT,
            ], true) && ($isSuperadmin || $user->can($perm)))
            ->values()
            ->all();

        $setting = AiSetting::current();

        $threads = AiChatThread::query()
            ->where('user_id', $user->id)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->take(30)
            ->get();

        $requestedThreadId = $request->integer('thread');
        $isNewThread = $request->boolean('new');

        $activeThread = null;
        if (! $isNewThread) {
            if ($requestedThreadId > 0) {
                $activeThread = $threads->firstWhere('id', $requestedThreadId);
            }
            $activeThread ??= $threads->first();
        }

        $savedMessages = $activeThread
            ? AiChatMessage::query()
                ->where('user_id', $user->id)
                ->where('thread_id', $activeThread->id)
                ->latest('id')
                ->take(50)
                ->get()
                ->reverse()
                ->values()
                ->map(function (AiChatMessage $msg) use ($user) {
                    $proposals = collect($msg->proposals ?? [])->map(function (array $proposal) use ($user) {
                        $status = (string) ($proposal['status'] ?? 'pending');
                        if ($status === 'pending' && ! Cache::has("ai_proposal:{$user->id}:".($proposal['id'] ?? ''))) {
                            $status = 'expired';
                        }

                        if (! empty($proposal['redirect_url'])) {
                            $proposal['redirect_url'] = $this->normalizeInternalPath((string) $proposal['redirect_url']);
                        }

                        $proposal['status'] = $status;

                        return $proposal;
                    })->values()->all();

                    return [
                        'id' => 'db-'.$msg->id,
                        'role' => $msg->role,
                        'content' => $msg->content,
                        'attachedMediaUrl' => $msg->attached_media_url,
                        'proposals' => $proposals,
                    ];
                })
                ->all()
            : [];

        return Inertia::render('admin/Assistant', [
            'aiReady' => AiSetting::isReady(),
            'providerModel' => $setting->model ?: '',
            'isSuperadmin' => $isSuperadmin,
            'allowedModules' => $allowedModules,
            'permissions' => $isSuperadmin ? AdminPermissions::keys() : $user->getAllPermissions()->pluck('name')->values()->all(),
            'threads' => $threads->map(fn (AiChatThread $t) => $this->formatThread($t))->values()->all(),
            'activeThreadId' => $activeThread?->id,
            'initialMessages' => $savedMessages,
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'thread_id' => ['nullable', 'integer'],
            'message' => ['required', 'string', 'max:4000'],
            'attached_media_url' => ['nullable', 'string', 'max:500'],
            'attached_media_urls' => ['nullable', 'array', 'max:10'],
            'attached_media_urls.*' => ['string', 'max:500'],
            'attached_document' => ['nullable', 'array'],
            'attached_document.filename' => ['required_with:attached_document', 'string', 'max:150'],
            'attached_document.title' => ['nullable', 'string', 'max:200'],
            'attached_document.cover_url' => ['nullable', 'string', 'max:500'],
            'attached_document.content' => ['required_with:attached_document', 'string', 'max:20000'],
            'attached_documents' => ['nullable', 'array', 'max:5'],
            'attached_documents.*.filename' => ['required', 'string', 'max:150'],
            'attached_documents.*.title' => ['nullable', 'string', 'max:200'],
            'attached_documents.*.cover_url' => ['nullable', 'string', 'max:500'],
            'attached_documents.*.content' => ['required', 'string', 'max:20000'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:12000'],
        ]);

        $user = $request->user();
        $thread = null;
        if (! empty($validated['thread_id'])) {
            $thread = AiChatThread::query()
                ->where('user_id', $user->id)
                ->find((int) $validated['thread_id']);
            if (! $thread) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Riwayat percakapan tidak ditemukan.',
                ], 404);
            }
        }

        try {
            $messageText = (string) $validated['message'];
            $attachedDocuments = array_values(array_filter([
                ...(is_array($validated['attached_document'] ?? null) ? [$validated['attached_document']] : []),
                ...(is_array($validated['attached_documents'] ?? null) ? $validated['attached_documents'] : []),
            ]));
            $attachedMediaUrls = array_values(array_unique(array_filter([
                ...(isset($validated['attached_media_url']) ? [(string) $validated['attached_media_url']] : []),
                ...(is_array($validated['attached_media_urls'] ?? null) ? array_map('strval', $validated['attached_media_urls']) : []),
            ])));
            $primaryMediaUrl = $attachedMediaUrls[0] ?? ($attachedDocuments[0]['cover_url'] ?? null);

            $result = $this->orchestrator->handleChat(
                user: $user,
                message: $messageText,
                history: $validated['history'] ?? [],
                attachedMediaUrl: $primaryMediaUrl,
                attachedDocument: $attachedDocuments[0] ?? null,
                attachedMediaUrls: $attachedMediaUrls,
                attachedDocuments: $attachedDocuments,
            );

            $now = now();
            if (! $thread) {
                $cleanTitle = preg_replace('/\s+/', ' ', trim($messageText)) ?: 'Obrolan Baru';
                $thread = AiChatThread::query()->create([
                    'user_id' => $user->id,
                    'title' => Str::limit($cleanTitle, 55),
                    'last_message_at' => $now,
                ]);
            } else {
                $thread->update(['last_message_at' => $now]);
            }

            $storedProposals = collect($result['proposals'] ?? [])
                ->map(fn (array $proposal) => [...$proposal, 'status' => 'pending'])
                ->values()
                ->all();

            $docNames = array_values(array_filter(array_map(
                fn (array $doc) => trim((string) ($doc['filename'] ?? '')),
                $attachedDocuments,
            )));
            $savedUserContent = count($docNames) > 0
                ? '[Lampiran dokumen: '.implode(', ', $docNames)."]\n{$messageText}"
                : $messageText;

            AiChatMessage::query()->create([
                'user_id' => $user->id,
                'thread_id' => $thread->id,
                'role' => 'user',
                'content' => $savedUserContent,
                'attached_media_url' => $primaryMediaUrl,
            ]);

            AiChatMessage::query()->create([
                'user_id' => $user->id,
                'thread_id' => $thread->id,
                'role' => 'assistant',
                'content' => $result['reply'],
                'proposals' => $storedProposals,
            ]);

            $this->pruneOldThreads($user->id, 30);

            return response()->json([
                'ok' => true,
                'thread' => $this->formatThread($thread->fresh() ?? $thread),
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

    public function extractDocument(Request $request, DocxImportService $docxService): JsonResponse
    {
        $request->validate([
            'document' => ['required', 'file', 'max:10240'],
        ], [
            'document.required' => 'Pilih file dokumen terlebih dahulu.',
            'document.max' => 'Ukuran file dokumen maksimal 10 MB.',
        ]);

        $file = $request->file('document');
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['docx', 'txt', 'md'], true)) {
            return response()->json([
                'ok' => false,
                'message' => 'Format dokumen yang didukung saat ini hanya .docx, .txt, atau .md.',
            ], 422);
        }

        $user = $request->user();
        $canPersistMedia = $user->hasRole('superadmin')
            || $user->can(AdminPermissions::MANAGE_POSTS)
            || $user->can(AdminPermissions::MANAGE_PAGES);

        if ($ext === 'docx') {
            try {
                $parsed = $docxService->parseUploadedDocx($file);
                $coverUrl = $canPersistMedia ? $parsed['cover_url'] : null;
                $content = $parsed['body_html'];

                if (! $canPersistMedia && count($parsed['stored_paths']) > 0) {
                    $docxService->cleanupStoredPaths($parsed['stored_paths']);
                    $content = trim(strip_tags(str_replace(['</p>', '</h2>', '</h3>', '</li>'], "\n", $content)));
                }

                return response()->json([
                    'ok' => true,
                    'filename' => Str::limit($file->getClientOriginalName(), 150, ''),
                    'title' => $parsed['title'],
                    'cover_url' => $coverUrl,
                    'extracted_images_count' => $canPersistMedia ? count($parsed['extracted_images']) : 0,
                    'content' => mb_substr($content, 0, 18000),
                ]);
            } catch (RuntimeException $exception) {
                return response()->json([
                    'ok' => false,
                    'message' => $exception->getMessage(),
                ], 422);
            }
        }

        $raw = (string) file_get_contents((string) $file->getRealPath());
        $utf8 = mb_convert_encoding($raw, 'UTF-8', 'UTF-8,ISO-8859-1,Windows-1252');
        $cleanText = trim(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $utf8));

        if ($cleanText === '') {
            return response()->json([
                'ok' => false,
                'message' => 'File teks/markdown kosong atau tidak terbaca.',
            ], 422);
        }

        $detectedTitle = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        if (preg_match('/^#\s+(.+)$/m', $cleanText, $matches) === 1) {
            $detectedTitle = trim($matches[1]);
        }

        return response()->json([
            'ok' => true,
            'filename' => Str::limit($file->getClientOriginalName(), 150, ''),
            'title' => Str::limit($detectedTitle, 150, ''),
            'cover_url' => null,
            'extracted_images_count' => 0,
            'content' => mb_substr($cleanText, 0, 18000),
        ]);
    }

    public function apply(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'proposal_id' => ['required', 'uuid'],
        ]);

        $proposalId = (string) $validated['proposal_id'];
        $outcome = $this->orchestrator->applyProposal($request->user(), $proposalId);
        $redirectUrl = $this->normalizeInternalPath($outcome['redirect_url']);

        $this->updatePersistedProposalState($request->user()->id, $proposalId, [
            'status' => 'applied',
            'result_message' => $outcome['message'],
            'redirect_url' => $redirectUrl,
        ]);

        return response()->json([
            'ok' => true,
            'message' => $outcome['message'],
            'redirect_url' => $redirectUrl,
        ]);
    }

    public function discard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'proposal_id' => ['required', 'uuid'],
        ]);

        $proposalId = (string) $validated['proposal_id'];
        $this->orchestrator->discardProposal($request->user(), $proposalId);
        $this->updatePersistedProposalState($request->user()->id, $proposalId, [
            'status' => 'discarded',
        ]);

        return response()->json([
            'ok' => true,
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'thread_id' => ['nullable', 'integer'],
        ]);

        $userId = $request->user()->id;
        if (! empty($validated['thread_id'])) {
            AiChatThread::query()
                ->where('user_id', $userId)
                ->whereKey((int) $validated['thread_id'])
                ->delete();
        } else {
            AiChatMessage::query()->where('user_id', $userId)->delete();
            AiChatThread::query()->where('user_id', $userId)->delete();
        }

        return response()->json([
            'ok' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $updates
     */
    private function updatePersistedProposalState(int $userId, string $proposalId, array $updates): void
    {
        $recentMessages = AiChatMessage::query()
            ->where('user_id', $userId)
            ->whereNotNull('proposals')
            ->latest('id')
            ->take(20)
            ->get();

        foreach ($recentMessages as $msg) {
            $proposals = $msg->proposals;
            if (! is_array($proposals) || count($proposals) === 0) {
                continue;
            }

            $changed = false;
            foreach ($proposals as $index => $item) {
                if (($item['id'] ?? null) === $proposalId) {
                    $proposals[$index] = [...$item, ...$updates];
                    $changed = true;
                }
            }

            if ($changed) {
                $msg->update(['proposals' => $proposals]);
                break;
            }
        }
    }

    private function pruneOldThreads(int $userId, int $keep): void
    {
        $keepIds = AiChatThread::query()
            ->where('user_id', $userId)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->take($keep)
            ->pluck('id');

        if ($keepIds->count() >= $keep) {
            AiChatThread::query()
                ->where('user_id', $userId)
                ->whereNotIn('id', $keepIds)
                ->delete();
        }
    }

    /**
     * @return array{id: int, title: string, updated_label: string}
     */
    private function formatThread(AiChatThread $thread): array
    {
        return [
            'id' => $thread->id,
            'title' => $thread->title,
            'updated_label' => ($thread->last_message_at ?? $thread->created_at)?->diffForHumans() ?? 'Baru saja',
        ];
    }

    private function normalizeInternalPath(string $url): string
    {
        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return '/admin';
        }

        $path = $parsed['path'] ?? '/admin';
        if (! str_starts_with($path, '/')) {
            $path = '/'.$path;
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?'.$parsed['query'] : '';
        $fragment = isset($parsed['fragment']) && $parsed['fragment'] !== '' ? '#'.$parsed['fragment'] : '';

        return $path.$query.$fragment;
    }
}
