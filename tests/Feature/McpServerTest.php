<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Passport;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        AdminPermissions::ensureExist();

        if (! file_exists(storage_path('oauth-private.key')) || ! file_exists(storage_path('oauth-public.key'))) {
            $this->artisan('passport:keys', ['--no-interaction' => true]);
        }
    }

    public function test_unauthenticated_mcp_request_returns_401_with_oauth_metadata_header(): void
    {
        $response = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ]);

        $response->assertStatus(401);
        $this->assertStringContainsString(
            'resource_metadata=',
            (string) $response->headers->get('WWW-Authenticate'),
        );

        $this->getJson('/.well-known/oauth-protected-resource/mcp/kunka')
            ->assertOk()
            ->assertJsonPath('scopes_supported.0', 'mcp:use');

        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('code_challenge_methods_supported.0', 'S256');
    }

    public function test_dynamic_client_registration_blocks_untrusted_redirect_domains(): void
    {
        $this->postJson('/oauth/register', [
            'client_name' => 'Phishing Client',
            'redirect_uris' => ['https://evil.example.com/callback'],
        ])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_redirect_uri');

        $this->postJson('/oauth/register', [
            'client_name' => 'Claude Connector',
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        ])
            ->assertCreated()
            ->assertJsonStructure(['client_id', 'redirect_uris']);
    }

    public function test_inactive_user_and_non_admin_are_blocked_from_mcp_endpoint(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->assignRole(Role::findOrCreate('superadmin', 'web'));

        Passport::actingAs($inactive, ['mcp:use'], 'api');

        $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ])
            ->assertStatus(403)
            ->assertJsonPath('ok', false);

        $regularUser = User::factory()->create(['is_active' => true]);
        Passport::actingAs($regularUser, ['mcp:use'], 'api');

        $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
        ])->assertStatus(403);
    }

    public function test_mcp_tools_list_is_scoped_by_rbac_permissions(): void
    {
        $editorVideosOnly = User::factory()->create(['is_active' => true]);
        $editorVideosOnly->assignRole(Role::findOrCreate('editor', 'web'));
        $editorVideosOnly->givePermissionTo(AdminPermissions::MANAGE_VIDEOS);

        Passport::actingAs($editorVideosOnly, ['mcp:use'], 'api');

        $response = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $response->assertOk();
        $toolNames = collect($response->json('result.tools'))->pluck('name')->all();

        $this->assertContains('list_videos', $toolNames);
        $this->assertContains('propose_upsert_video', $toolNames);
        $this->assertContains('confirm_proposal', $toolNames);
        $this->assertNotContains('propose_create_post_draft', $toolNames);
        $this->assertNotContains('propose_update_hero_text', $toolNames);
    }

    public function test_mcp_enforces_two_step_propose_then_confirm_and_user_isolation(): void
    {
        $adminA = User::factory()->create(['is_active' => true]);
        $adminA->assignRole(Role::findOrCreate('superadmin', 'web'));

        $adminB = User::factory()->create(['is_active' => true]);
        $adminB->assignRole(Role::findOrCreate('superadmin', 'web'));

        Passport::actingAs($adminA, ['mcp:use'], 'api');

        $proposeResponse = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'propose_create_post_draft',
                'arguments' => [
                    'title' => 'Pengumuman MCP Kun Karima',
                    'category' => 'umum',
                    'body_html' => '<p>Pengumuman resmi dibuat melalui konektor MCP.</p>',
                ],
            ],
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $proposeResponse->assertOk();
        $this->assertFalse((bool) $proposeResponse->json('result.isError'));

        $proposalJson = json_decode((string) $proposeResponse->json('result.content.0.text'), true);
        $this->assertSame('proposal_created', $proposalJson['status'] ?? null);
        $proposalId = (string) ($proposalJson['proposal_id'] ?? '');
        $this->assertNotEmpty($proposalId);

        // Database harus tetap bersih sebelum confirm_proposal dipanggil.
        $this->assertDatabaseCount('posts', 0);

        // Admin lain tidak boleh mengonfirmasi proposal milik Admin A.
        Passport::actingAs($adminB, ['mcp:use'], 'api');
        $hijackConfirm = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => [
                'name' => 'confirm_proposal',
                'arguments' => ['proposal_id' => $proposalId],
            ],
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $hijackConfirm->assertOk();
        $this->assertTrue((bool) $hijackConfirm->json('result.isError'));
        $this->assertDatabaseCount('posts', 0);

        // Konfirmasi oleh Admin A berhasil membuat post draft dan mencatat activity_log.
        Passport::actingAs($adminA, ['mcp:use'], 'api');
        $confirmResponse = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 12,
            'method' => 'tools/call',
            'params' => [
                'name' => 'confirm_proposal',
                'arguments' => ['proposal_id' => $proposalId],
            ],
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $confirmResponse->assertOk();
        $this->assertFalse((bool) $confirmResponse->json('result.isError'));

        $this->assertDatabaseHas('posts', [
            'title' => 'Pengumuman MCP Kun Karima',
            'status' => Post::STATUS_DRAFT,
            'user_id' => $adminA->id,
        ]);

        $this->assertSame(1, Activity::query()->where('log_name', 'mcp_ai')->where('causer_id', $adminA->id)->count());

        // Proposal sekali pakai: pengulangan confirm dengan ID yang sama harus ditolak.
        $replayResponse = $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 13,
            'method' => 'tools/call',
            'params' => [
                'name' => 'confirm_proposal',
                'arguments' => ['proposal_id' => $proposalId],
            ],
        ], ['MCP-Protocol-Version' => '2025-11-25']);

        $replayResponse->assertOk();
        $this->assertTrue((bool) $replayResponse->json('result.isError'));
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_admin_mcp_guide_settings_toggle_and_token_revocation(): void
    {
        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole(Role::findOrCreate('editor', 'web'));
        $editor->givePermissionTo(AdminPermissions::MANAGE_VIDEOS);

        $otherEditor = User::factory()->create(['is_active' => true]);
        $otherEditor->assignRole(Role::findOrCreate('editor', 'web'));
        $otherEditor->givePermissionTo(AdminPermissions::MANAGE_POSTS);

        // Halaman Panduan MCP dapat diakses oleh Editor dan Superadmin sesuai RBAC tool-nya.
        $this->actingAs($editor)
            ->get(route('admin.mcp.guide'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mcpEnabled', true)
                ->where('userRole', 'Editor')
                ->where('oauthInfo.scope', 'mcp:use')
                ->where('readTools.0.name', 'list_videos')
                ->has('readTools', 1)
                ->has('writeTools', 2)
                ->where('writeTools.0.name', 'propose_upsert_video')
                ->has('writeTools.0.parameters', 5)
                ->where('writeTools.1.name', 'confirm_proposal')
                ->where('writeTools.1.parameters.0.name', 'proposal_id')
            );

        // Editor dilarang mengubah pengaturan global MCP.
        $this->actingAs($editor)
            ->post(route('admin.settings.mcp.update'), ['mcp_enabled' => false])
            ->assertForbidden();

        // Superadmin dapat mematikan akses Remote MCP secara global.
        $this->actingAs($superadmin)
            ->post(route('admin.settings.mcp.update'), ['mcp_enabled' => false])
            ->assertRedirect();

        Passport::actingAs($superadmin, ['mcp:use'], 'api');
        $this->postJson('/mcp/kunka', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ])->assertStatus(503);

        // Buat token OAuth dummy untuk menguji pencabutan akses.
        $clientId = (string) Str::uuid();
        DB::table('oauth_clients')->insert([
            'id' => $clientId,
            'name' => 'Claude HP',
            'redirect_uris' => json_encode(['https://claude.ai/api/mcp/auth_callback']),
            'grant_types' => json_encode(['authorization_code', 'refresh_token']),
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tokenId = Str::random(40);
        DB::table('oauth_access_tokens')->insert([
            'id' => $tokenId,
            'user_id' => $editor->id,
            'client_id' => $clientId,
            'scopes' => json_encode(['mcp:use']),
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
            'expires_at' => now()->addDays(7),
        ]);

        // Editor lain tidak boleh mencabut token milik editor ini.
        $this->actingAs($otherEditor)
            ->post(route('admin.mcp.tokens.revoke', $tokenId))
            ->assertForbidden();

        // Pemilik token dapat mencabut tokennya sendiri.
        $this->actingAs($editor)
            ->post(route('admin.mcp.tokens.revoke', $tokenId))
            ->assertRedirect();

        $this->assertDatabaseHas('oauth_access_tokens', [
            'id' => $tokenId,
            'revoked' => true,
        ]);
    }
}
