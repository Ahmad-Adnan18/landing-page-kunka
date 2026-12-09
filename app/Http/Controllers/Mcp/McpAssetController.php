<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\Ai\AssistantOrchestrator;
use App\Services\Ai\AssistantToolRegistry;
use App\Services\Cms\DocxImportService;
use App\Services\ImageService;
use App\Support\AdminPermissions;
use App\Support\ValidationRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Provides OAuth-protected multipart endpoints for local AI agents (e.g. Antigravity) to upload media or .docx batches without LLM base64 copying.
 */
class McpAssetController extends Controller
{
    public function uploadMedia(Request $request, ImageService $images): JsonResponse
    {
        $user = $request->user('api') ?? $request->user();
        abort_unless(
            $user && ($user->hasRole('superadmin') || $user->can(AdminPermissions::MANAGE_POSTS) || $user->can(AdminPermissions::MANAGE_PAGES)),
            403,
            'Akun Anda tidak memiliki izin mengunggah media berita.',
        );

        $request->validate(
            ['image' => ValidationRules::imageUpload(required: true)],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        $path = $images->storeAsWebp($request->file('image'), 'news-inline', maxWidth: 1400);

        return response()->json([
            'ok' => true,
            'path' => $path,
            'url' => Storage::url($path),
        ]);
    }

    public function importDocx(
        Request $request,
        DocxImportService $docxService,
        AssistantToolRegistry $registry,
        AssistantOrchestrator $orchestrator,
    ): JsonResponse {
        $user = $request->user('api') ?? $request->user();
        abort_unless(
            $user && ($user->hasRole('superadmin') || $user->can(AdminPermissions::MANAGE_POSTS)),
            403,
            'Akun Anda tidak memiliki izin mengelola Berita & Pengumuman.',
        );

        $validated = $request->validate(
            [
                'files' => ['required', 'array', 'min:1', 'max:20'],
                'files.*' => ['required', 'file', 'max:10240'],
                'category' => ['nullable', 'string', Rule::in(array_keys(Post::CATEGORIES))],
                'skip_duplicates' => ['nullable', 'boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );

        /** @var list<UploadedFile> $uploadedFiles */
        $uploadedFiles = $request->file('files', []);
        foreach ($uploadedFiles as $file) {
            if (strtolower($file->getClientOriginalExtension()) !== 'docx') {
                return response()->json([
                    'ok' => false,
                    'message' => 'Hanya file berformat .docx yang diizinkan (file bermasalah: '.$file->getClientOriginalName().').',
                ], 422);
            }
        }

        $category = (string) ($validated['category'] ?? 'umum');
        $skipDuplicates = array_key_exists('skip_duplicates', $validated) ? (bool) $validated['skip_duplicates'] : true;

        $allStoredPaths = [];
        $pathsByNormalizedTitle = [];
        $articles = [];

        try {
            foreach ($uploadedFiles as $file) {
                $parsed = $docxService->parseUploadedDocx($file);
                $allStoredPaths = [...$allStoredPaths, ...$parsed['stored_paths']];
                $pathsByNormalizedTitle[mb_strtolower($parsed['title'])] = [
                    ...($pathsByNormalizedTitle[mb_strtolower($parsed['title'])] ?? []),
                    ...$parsed['stored_paths'],
                ];

                $articles[] = [
                    'title' => $parsed['title'],
                    'category' => $category,
                    'excerpt' => $parsed['excerpt'],
                    'body_html' => $parsed['body_html'],
                    'cover_url' => $parsed['cover_url'],
                    'extracted_images_count' => count($parsed['extracted_images']),
                ];
            }

            $outcome = $registry->buildBatchCreatePostsProposal([
                'articles' => $articles,
                'skip_duplicates' => $skipDuplicates,
            ]);

            if ($outcome['kind'] !== 'proposal' || ! isset($outcome['proposal'])) {
                $docxService->cleanupStoredPaths($allStoredPaths);

                return response()->json([
                    'ok' => false,
                    'message' => (string) ($outcome['output']['error'] ?? 'Gagal menyiapkan batch artikel .docx.'),
                ], 422);
            }

            foreach ($outcome['proposal']['payload']['skipped_titles'] ?? [] as $skippedTitle) {
                $key = mb_strtolower(trim((string) $skippedTitle));
                if (! empty($pathsByNormalizedTitle[$key])) {
                    $docxService->cleanupStoredPaths($pathsByNormalizedTitle[$key]);
                    unset($pathsByNormalizedTitle[$key]);
                }
            }

            $preview = $orchestrator->stageProposal($user, $outcome['proposal']);

            return response()->json([
                'ok' => true,
                'status' => 'proposal_created',
                'proposal_id' => $preview['id'],
                'module' => $preview['module'],
                'action_label' => $preview['action_label'],
                'summary' => $preview['summary'],
                'before' => $preview['before'],
                'after' => $preview['after'],
                'warnings' => $preview['warnings'],
                'articles_preview' => array_map(fn (array $a) => [
                    'title' => $a['title'],
                    'category' => $a['category'],
                    'cover_url' => $a['cover_url'],
                    'extracted_images_count' => $a['extracted_images_count'],
                ], $articles),
                'next_step' => 'BELUM TERSIMPAN ke database. Tampilkan ringkasan Sebelum vs Sesudah ini ke pengguna terlebih dahulu, lalu panggil tool MCP confirm_proposal dengan proposal_id ini setelah pengguna menyetujui.',
            ]);
        } catch (\Throwable $exception) {
            $docxService->cleanupStoredPaths($allStoredPaths);

            return response()->json([
                'ok' => false,
                'message' => $exception->getMessage() ?: 'Gagal mengekstrak file .docx.',
            ], 422);
        }
    }
}
