<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Ai\AssistantToolRegistry;
use App\Support\AdminPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Displays the Remote MCP setup documentation, user-scoped tool catalog, and OAuth token revocation controls.
 */
class McpGuideController extends Controller
{
    public function index(Request $request, AssistantToolRegistry $registry): Response
    {
        $user = $request->user();
        $isSuperadmin = $user->hasRole('superadmin');
        $declarations = $registry->declarationsFor($user);

        $readTools = [];
        $writeTools = [];
        foreach ($declarations as $tool) {
            $fn = $tool['function'] ?? [];
            $name = (string) ($fn['name'] ?? '');
            $item = [
                'name' => $name,
                'description' => (string) ($fn['description'] ?? ''),
                'parameters' => $this->normalizeParameters($fn['parameters'] ?? []),
            ];
            if (str_starts_with($name, 'propose_')) {
                $writeTools[] = $item;
            } else {
                $readTools[] = $item;
            }
        }

        if (count($declarations) > 0) {
            $writeTools[] = [
                'name' => 'confirm_proposal',
                'description' => 'Menerapkan usulan perubahan berdasarkan proposal_id setelah pengguna memberi persetujuan eksplisit.',
                'parameters' => [
                    [
                        'name' => 'proposal_id',
                        'type' => 'string (UUID)',
                        'required' => true,
                        'description' => 'UUID proposal_id yang dikembalikan oleh tool propose_* (berlaku 15 menit, sekali pakai).',
                        'enum' => [],
                        'item_fields' => [],
                    ],
                ],
            ];
        }

        $allowedModules = collect(AdminPermissions::labels())
            ->filter(fn (string $label, string $perm) => ! in_array($perm, [
                AdminPermissions::MANAGE_DONATIONS,
                AdminPermissions::USE_AI_ASSISTANT,
            ], true) && ($isSuperadmin || $user->can($perm)))
            ->values()
            ->all();

        $origin = rtrim($request->getSchemeAndHttpHost(), '/');

        return Inertia::render('admin/McpGuide', [
            'mcpEnabled' => Setting::getValue('mcp_enabled', '1') === '1',
            'mcpEndpoint' => $this->resolveMcpEndpoint($request),
            'isSuperadmin' => $isSuperadmin,
            'userRole' => $isSuperadmin ? 'Superadmin' : 'Editor',
            'allowedModules' => $allowedModules,
            'readTools' => $readTools,
            'writeTools' => $writeTools,
            'tokens' => self::activeTokensFor($user->id),
            'allowedRedirectDomains' => config('mcp.redirect_domains', []),
            'allowedCustomSchemes' => config('mcp.custom_schemes', []),
            'oauthInfo' => [
                'protocol' => 'MCP Streamable HTTP (JSON-RPC 2.0)',
                'auth' => 'OAuth 2.1 + PKCE (S256)',
                'scope' => 'mcp:use',
                'protected_resource_url' => "{$origin}/.well-known/oauth-protected-resource/mcp/kunka",
                'authorization_server_url' => "{$origin}/.well-known/oauth-authorization-server",
                'registration_url' => "{$origin}/oauth/register",
                'authorization_url' => "{$origin}/oauth/authorize",
                'token_url' => "{$origin}/oauth/token",
                'import_docx_url' => "{$origin}/mcp/kunka/import-docx",
                'upload_media_url' => "{$origin}/mcp/kunka/upload-media",
                'rate_limit_mcp' => '60 permintaan / menit',
                'rate_limit_register' => '20 permintaan / menit',
                'proposal_ttl_minutes' => 15,
            ],
        ]);
    }

    public function toggle(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'mcp_enabled' => ['required', 'boolean'],
        ]);

        Setting::setValue('mcp_enabled', $validated['mcp_enabled'] ? '1' : '0');

        activity('mcp_ai')
            ->causedBy($request->user())
            ->withProperties(['mcp_enabled' => (bool) $validated['mcp_enabled']])
            ->log($validated['mcp_enabled'] ? 'Mengaktifkan akses Remote MCP Server' : 'Menonaktifkan akses Remote MCP Server');

        return back()->with(
            'success',
            $validated['mcp_enabled']
                ? 'Remote MCP Server (/mcp/kunka) diaktifkan.'
                : 'Remote MCP Server (/mcp/kunka) dinonaktifkan sementara.',
        );
    }

    public function revokeToken(Request $request, string $tokenId): RedirectResponse
    {
        $user = $request->user();

        $token = DB::table('oauth_access_tokens')
            ->where('id', $tokenId)
            ->first(['id', 'user_id', 'client_id', 'revoked']);

        abort_if(! $token, 404, 'Token akses MCP tidak ditemukan.');

        if (! $user->hasRole('superadmin') && (int) $token->user_id !== $user->id) {
            abort(403, 'Anda hanya dapat mencabut akses MCP milik akun Anda sendiri.');
        }

        DB::table('oauth_access_tokens')
            ->where('id', $tokenId)
            ->update(['revoked' => true, 'updated_at' => now()]);

        DB::table('oauth_refresh_tokens')
            ->where('access_token_id', $tokenId)
            ->update(['revoked' => true]);

        activity('mcp_ai')
            ->causedBy($user)
            ->withProperties(['revoked_token_id' => $tokenId, 'target_user_id' => $token->user_id])
            ->log('Mencabut token koneksi Remote MCP');

        return back()->with('success', 'Akses aplikasi MCP berhasil dicabut.');
    }

    /**
     * Fetch active OAuth tokens joined with client and user names for revocation UI.
     *
     * @return list<array{id: string, client_name: string, user_name: string, user_email: string, created_at: string, expires_at: string}>
     */
    public static function activeTokensFor(?int $userId = null): array
    {
        return DB::table('oauth_access_tokens as t')
            ->leftJoin('oauth_clients as c', 'c.id', '=', 't.client_id')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->where('t.revoked', false)
            ->where(function ($query): void {
                $query->whereNull('t.expires_at')->orWhere('t.expires_at', '>', now());
            })
            ->when($userId !== null, fn ($q) => $q->where('t.user_id', $userId))
            ->orderByDesc('t.created_at')
            ->take(25)
            ->get([
                't.id',
                'c.name as client_name',
                'u.name as user_name',
                'u.email as user_email',
                't.created_at',
                't.expires_at',
            ])
            ->map(fn ($row) => [
                'id' => (string) $row->id,
                'client_name' => (string) ($row->client_name ?: 'MCP Client'),
                'user_name' => (string) ($row->user_name ?: '-'),
                'user_email' => (string) ($row->user_email ?: '-'),
                'created_at' => $row->created_at ? date('d M Y H:i', strtotime((string) $row->created_at)) : '-',
                'expires_at' => $row->expires_at ? date('d M Y', strtotime((string) $row->expires_at)) : 'Tidak kedaluwarsa',
            ])
            ->values()
            ->all();
    }

    private function resolveMcpEndpoint(Request $request): string
    {
        return rtrim($request->getSchemeAndHttpHost(), '/').'/mcp/kunka';
    }

    /**
     * Extract flattened parameter descriptors (including array item schemas) for UI and Markdown docs export.
     *
     * @param  array<string, mixed>|object  $schema
     * @return list<array<string, mixed>>
     */
    private function normalizeParameters(array|object $schema): array
    {
        $schemaArr = is_array($schema) ? $schema : (array) $schema;
        $properties = $schemaArr['properties'] ?? [];
        if ($properties instanceof \stdClass) {
            $properties = (array) $properties;
        }
        if (! is_array($properties) || count($properties) === 0) {
            return [];
        }

        $required = is_array($schemaArr['required'] ?? null) ? $schemaArr['required'] : [];
        $result = [];

        foreach ($properties as $name => $rawDef) {
            $def = is_array($rawDef) ? $rawDef : (array) $rawDef;
            $type = (string) ($def['type'] ?? 'string');
            $itemFields = [];

            if ($type === 'array' && is_array($def['items'] ?? null)) {
                $itemType = (string) ($def['items']['type'] ?? 'any');
                if ($itemType === 'object') {
                    $type = 'array<object>';
                    $itemFields = $this->normalizeParameters($def['items']);
                } else {
                    $type = "array<{$itemType}>";
                }
            }

            $result[] = [
                'name' => (string) $name,
                'type' => $type,
                'required' => in_array($name, $required, true),
                'description' => (string) ($def['description'] ?? ''),
                'enum' => array_values(array_map('strval', is_array($def['enum'] ?? null) ? $def['enum'] : [])),
                'item_fields' => $itemFields,
            ];
        }

        return $result;
    }
}
