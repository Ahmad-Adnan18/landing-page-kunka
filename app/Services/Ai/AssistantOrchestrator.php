<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use App\Models\User;
use App\Services\PublicSiteService;
use App\Support\AdminPermissions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Orchestrates permission-scoped tool-calling turns and human-confirmed proposal execution.
 */
class AssistantOrchestrator
{
    private const MAX_TOOL_TURNS = 6;

    public function __construct(
        private readonly OpenAiCompatibleClient $client,
        private readonly AssistantToolRegistry $tools,
        private readonly PublicSiteService $publicSite,
    ) {}

    /**
     * Process an admin chat turn, running read tools and returning text + safe confirmation cards.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @param  array<string, mixed>|null  $attachedDocument
     * @param  list<string>  $attachedMediaUrls
     * @param  list<array<string, mixed>>  $attachedDocuments
     * @return array{reply: string, proposals: list<array<string, mixed>>}
     */
    public function handleChat(
        User $user,
        string $message,
        array $history = [],
        ?string $attachedMediaUrl = null,
        ?array $attachedDocument = null,
        array $attachedMediaUrls = [],
        array $attachedDocuments = [],
    ): array {
        $setting = AiSetting::current();
        if (! $setting->is_enabled) {
            throw new RuntimeException('Asisten Konten AI belum diaktifkan oleh Superadmin di menu Pengaturan Situs.');
        }

        $apiKey = $setting->decryptedApiKey();
        if (! $apiKey || ! $setting->base_url || ! $setting->model) {
            throw new RuntimeException('Konfigurasi provider AI atau API Key belum lengkap. Hubungi Superadmin.');
        }

        if (! $user->hasRole('superadmin') && ! $user->can(AdminPermissions::USE_AI_ASSISTANT)) {
            throw new RuntimeException('Akun Anda belum memiliki hak akses menu Asisten Konten AI.');
        }

        $toolDeclarations = $this->tools->declarationsFor($user);
        $mediaUrls = count($attachedMediaUrls) > 0
            ? array_values(array_unique(array_filter($attachedMediaUrls)))
            : ($attachedMediaUrl ? [$attachedMediaUrl] : []);
        $documents = count($attachedDocuments) > 0
            ? $attachedDocuments
            : ($attachedDocument ? [$attachedDocument] : []);

        $messages = $this->buildMessages($user, $message, $history, $mediaUrls, count($toolDeclarations) > 0, $documents);
        $proposals = [];
        $finalReply = '';

        for ($turn = 0; $turn < self::MAX_TOOL_TURNS; $turn++) {
            $result = $this->client->chat(
                baseUrl: (string) $setting->base_url,
                apiKey: $apiKey,
                model: (string) $setting->model,
                messages: $messages,
                tools: $toolDeclarations,
                maxTokens: (int) ($setting->max_tokens ?: 1200),
            );

            $finalReply = $result['content'];
            $calls = $result['tool_calls'];

            if (count($calls) === 0) {
                break;
            }

            $assistantToolCalls = [];
            $toolMessages = [];

            foreach ($calls as $call) {
                $assistantToolCalls[] = [
                    'id' => $call['id'],
                    'type' => 'function',
                    'function' => [
                        'name' => $call['name'],
                        'arguments' => json_encode($call['arguments'], JSON_UNESCAPED_UNICODE) ?: '{}',
                    ],
                ];

                $outcome = $this->tools->handleToolCall($user, $call['name'], $call['arguments']);

                if ($outcome['kind'] === 'proposal' && isset($outcome['proposal'])) {
                    $proposals[] = $this->stageProposal($user, $outcome['proposal']);
                }

                $toolMessages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $call['id'],
                    'content' => json_encode($outcome['output'], JSON_UNESCAPED_UNICODE) ?: '{}',
                ];
            }

            $messages[] = [
                'role' => 'assistant',
                'content' => $finalReply !== '' ? $finalReply : null,
                'tool_calls' => $assistantToolCalls,
            ];

            foreach ($toolMessages as $toolMsg) {
                $messages[] = $toolMsg;
            }
        }

        if ($finalReply === '' && count($proposals) > 0) {
            $finalReply = 'Saya sudah menyiapkan usulan perubahan di kartu pratinjau di bawah. Silakan periksa detailnya lalu klik Terapkan Perubahan jika sudah sesuai.';
        }

        return [
            'reply' => $finalReply !== '' ? $finalReply : 'Maaf, saya belum menerima jawaban teks dari model AI. Coba perjelas instruksi Anda.',
            'proposals' => $proposals,
        ];
    }

    /**
     * Cache a validated proposal for 15 minutes per user and return its client-safe preview card.
     *
     * @param  array<string, mixed>  $proposal
     * @return array<string, mixed>
     */
    public function stageProposal(User $user, array $proposal): array
    {
        Cache::put(
            $this->proposalCacheKey($user->id, (string) $proposal['id']),
            $proposal,
            now()->addMinutes(15),
        );

        return $this->toClientProposal($proposal);
    }

    /**
     * Atomically apply a previously proposed change after explicit user confirmation.
     *
     * @return array{message: string, redirect_url: string}
     */
    public function applyProposal(User $user, string $proposalId, string $logName = 'asisten_ai'): array
    {
        $proposal = Cache::pull($this->proposalCacheKey($user->id, $proposalId));

        if (! is_array($proposal)) {
            abort(422, 'Usulan perubahan tidak ditemukan atau sudah kedaluwarsa. Minta asisten membuat ulang usulan.');
        }

        try {
            return DB::transaction(function () use ($user, $proposal, $logName) {
                $result = $this->tools->commitProposal($user, $proposal);
                $sourceLabel = $logName === 'mcp_ai' ? 'MCP Client' : 'Asisten Konten AI';

                activity($logName)
                    ->causedBy($user)
                    ->withProperties([
                        'tool' => $proposal['tool'] ?? null,
                        'module' => $proposal['module'] ?? null,
                        'summary' => $proposal['summary'] ?? null,
                    ])
                    ->log("Menerapkan perubahan via {$sourceLabel}: ".($proposal['action_label'] ?? 'Konten'));

                return $result;
            });
        } catch (\Throwable $exception) {
            Log::error('AI assistant proposal commit failed', [
                'user_id' => $user->id,
                'proposal_id' => $proposalId,
                'source' => $logName,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function discardProposal(User $user, string $proposalId): void
    {
        Cache::forget($this->proposalCacheKey($user->id, $proposalId));
    }

    /**
     * @param  list<array{role: string, content: string}>  $history
     * @param  list<string>  $attachedMediaUrls
     * @param  list<array<string, mixed>>  $attachedDocuments
     * @return list<array<string, mixed>>
     */
    private function buildMessages(
        User $user,
        string $message,
        array $history,
        array $attachedMediaUrls,
        bool $hasContentTools = true,
        array $attachedDocuments = [],
    ): array {
        $site = $this->publicSite->siteInfo();
        $roleLabel = $user->hasRole('superadmin') ? 'Superadmin' : 'Editor';

        $rules = $hasContentTools
            ? [
                'Aturan ketat:',
                '1. Selalu baca data terbaru memakai tool baca (get_hero_and_portal, list_posts, list_videos, list_programs_and_schedules, list_psb_and_faqs, list_media) sebelum mengusulkan edit agar ID dan isi saat ini akurat.',
                '2. Jangan pernah mengarang URL gambar, slug, atau ID data. Untuk gambar sampul berita, pakai HANYA URL dari list_media, [Lampiran gambar ...], atau hasil ekstraksi [Lampiran dokumen ...] dari pengguna.',
                '3. WAJIB memanggil tool propose_* (propose_create_post_draft, propose_update_post_draft, propose_upsert_video, propose_upsert_program, propose_upsert_schedule, propose_upsert_faq, propose_update_hero_text, propose_update_portal_slides, propose_update_profile_text) setiap kali admin meminta membuat atau mengubah konten agar muncul KARTU PRATINJAU di UI. Jangan hanya menulis teks contoh di chat tanpa memanggil tool propose_*.',
                '4. Semua tool propose_* hanya membuat USULAN PRATINJAU (belum tersimpan). Jelaskan ringkas apa yang disiapkan lalu arahkan pengguna meninjau kartu pratinjau dan menekan tombol Terapkan Perubahan.',
                '5. Untuk berita baru, selalu berstatus Draf (draft) supaya admin meninjau dulu sebelum menekan Terbitkan di menu Berita.',
                '6. Jika admin meminta aksi yang sengaja dibatasi demi keamanan (hapus data, terbitkan berita langsung, ubah nomor WhatsApp/tujuan donasi, ubah biaya/syarat PSB, ubah foto carousel/pengasuh, atau kelola pengguna/role), sampaikan dengan jujur batasannya dan arahkan ke menu panel admin terkait.',
            ]
            : [
                'Mode saat ini: Konsultasi & Penyusunan Draf Teks.',
                'Pengguna ini hanya diberi izin menu Asisten Konten AI (tanpa izin mengubah langsung modul konten website), sehingga tidak ada tool baca/tulis modul CMS yang aktif.',
                'Bantu pengguna menyusun draf berita, pengumuman, redaksi jadwal, pertanyaan FAQ, ide konten, atau menjawab pertanyaan umum dengan rapi dan siap disalin, tanpa berpura-pura menyimpan atau mengubah data di website.',
            ];

        $systemPrompt = implode("\n", [
            "Anda adalah Asisten Konten resmi panel admin {$site['name']}.",
            "Pengguna saat ini: {$user->name} (Peran: {$roleLabel}). Berkomunikasilah dengan bahasa Indonesia yang sopan, ringkas, dan mudah dipahami pengurus pondok non-teknis.",
            ...$rules,
        ]);

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        foreach (array_slice($history, -10) as $turn) {
            $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $text = trim((string) ($turn['content'] ?? ''));
            if ($text !== '') {
                $messages[] = ['role' => $role, 'content' => mb_substr($text, 0, 2000)];
            }
        }

        $userContent = trim($message);
        $mediaCount = count($attachedMediaUrls);
        foreach ($attachedMediaUrls as $idx => $mediaUrl) {
            $prefix = $mediaCount > 1 ? 'Lampiran gambar '.($idx + 1) : 'Lampiran gambar';
            $userContent .= "\n\n[{$prefix} yang baru diunggah admin: {$mediaUrl}]";
        }

        $validDocs = array_values(array_filter(
            $attachedDocuments,
            fn ($doc) => is_array($doc) && ! empty($doc['content']),
        ));
        $docCount = count($validDocs);
        if ($docCount > 0) {
            $perDocLimit = max(4000, intdiv(24000, $docCount));
            foreach ($validDocs as $idx => $doc) {
                $docName = (string) ($doc['filename'] ?? 'dokumen');
                $docTitle = trim((string) ($doc['title'] ?? ''));
                $docCover = trim((string) ($doc['cover_url'] ?? ''));
                $docContent = mb_substr((string) $doc['content'], 0, $perDocLimit);
                $prefix = $docCount > 1 ? 'Lampiran dokumen '.($idx + 1) : 'Lampiran dokumen';

                $userContent .= "\n\n[{$prefix} dari admin: {$docName}]";
                if ($docTitle !== '') {
                    $userContent .= "\nJudul terdeteksi: {$docTitle}";
                }
                if ($docCover !== '') {
                    $userContent .= "\nFoto sampul hasil ekstraksi dokumen: {$docCover}";
                }
                $userContent .= "\nIsi dokumen:\n{$docContent}";
            }
        }

        $messages[] = ['role' => 'user', 'content' => $userContent];

        return $messages;
    }

    /**
     * @param  array<string, mixed>  $proposal
     * @return array<string, mixed>
     */
    private function toClientProposal(array $proposal): array
    {
        return [
            'id' => $proposal['id'],
            'module' => $proposal['module'],
            'action_label' => $proposal['action_label'],
            'summary' => $proposal['summary'],
            'before' => $proposal['before'],
            'after' => $proposal['after'],
            'warnings' => $proposal['warnings'] ?? [],
        ];
    }

    private function proposalCacheKey(int $userId, string $proposalId): string
    {
        return "ai_proposal:{$userId}:{$proposalId}";
    }
}
