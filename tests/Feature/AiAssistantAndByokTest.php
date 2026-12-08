<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AiAssistantAndByokTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        AdminPermissions::ensureExist();
    }

    public function test_superadmin_byok_key_is_encrypted_masked_and_never_logged_or_leaked(): void
    {
        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole(Role::findOrCreate('editor', 'web'));
        $editor->givePermissionTo(AdminPermissions::MANAGE_POSTS);

        $this->actingAs($editor)
            ->post(route('admin.settings.ai.update'), [
                'is_enabled' => true,
                'provider_preset' => 'openai',
                'base_url' => 'https://api.openai.com/v1',
                'model' => 'gpt-4o-mini',
                'max_tokens' => 1200,
                'api_key' => 'sk-hacker-9999',
            ])
            ->assertForbidden();

        $secretKey = 'sk-secret-test-9876';

        $this->actingAs($superadmin)
            ->post(route('admin.settings.ai.update'), [
                'is_enabled' => true,
                'provider_preset' => 'openai',
                'base_url' => 'https://api.openai.com/v1',
                'model' => 'gpt-4o-mini',
                'max_tokens' => 1200,
                'api_key' => $secretKey,
            ])
            ->assertRedirect();

        $stored = AiSetting::query()->firstOrFail();
        $this->assertTrue($stored->is_enabled);
        $this->assertSame('9876', $stored->api_key_last4);
        $this->assertNotSame($secretKey, $stored->api_key_encrypted);
        $this->assertSame($secretKey, Crypt::decryptString($stored->api_key_encrypted));

        $settingsPage = $this->actingAs($superadmin)->get(route('admin.settings.index'));
        $settingsPage->assertOk();
        $settingsPage->assertInertia(fn (Assert $page) => $page
            ->where('aiSetting.has_api_key', true)
            ->where('aiSetting.api_key_masked', '••••••••9876')
            ->missing('aiSetting.api_key_encrypted')
            ->missing('aiSetting.api_key')
        );
        $this->assertStringNotContainsString($secretKey, $settingsPage->getContent());

        $logDump = json_encode(Activity::query()->get()->toArray());
        $this->assertIsString($logDump);
        $this->assertStringNotContainsString($secretKey, $logDump);
    }

    public function test_ssrf_base_urls_are_rejected_for_ai_settings_and_connection_tests(): void
    {
        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole(Role::findOrCreate('superadmin', 'web'));

        foreach ([
            'http://api.openai.com/v1',
            'https://127.0.0.1/v1',
            'https://169.254.169.254/latest',
            'https://192.168.1.1/v1',
            'https://localhost:8080/v1',
        ] as $badUrl) {
            $this->actingAs($superadmin)
                ->from(route('admin.settings.index'))
                ->post(route('admin.settings.ai.update'), [
                    'is_enabled' => false,
                    'provider_preset' => 'custom',
                    'base_url' => $badUrl,
                    'model' => 'test-model',
                    'max_tokens' => 1000,
                ])
                ->assertSessionHasErrors('base_url');

            $this->actingAs($superadmin)
                ->postJson(route('admin.settings.ai.test'), [
                    'base_url' => $badUrl,
                    'model' => 'test-model',
                    'api_key' => 'sk-test-1234',
                ])
                ->assertStatus(422);
        }
    }

    public function test_superadmin_can_test_stored_ai_connection_without_retyping_key(): void
    {
        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $ai = AiSetting::current();
        $ai->fill([
            'is_enabled' => true,
            'provider_preset' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'model' => 'gemini-2.5-flash',
        ]);
        $ai->setPlainApiKey('AIzaSyTestSecretKey4321');
        $ai->save();

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['role' => 'assistant', 'content' => 'OK']],
                ],
            ], 200),
        ]);

        $this->actingAs($superadmin)
            ->postJson(route('admin.settings.ai.test'), [
                'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
                'model' => 'gemini-2.5-flash',
                'api_key' => null,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_ai_assistant_uses_preview_then_atomic_apply_and_enforces_rbac(): void
    {
        $ai = AiSetting::current();
        $ai->fill([
            'is_enabled' => true,
            'provider_preset' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'model' => 'gpt-4o-mini',
        ]);
        $ai->setPlainApiKey('sk-live-test-key-1111');
        $ai->save();

        $editorPosts = User::factory()->create(['is_active' => true]);
        $editorPosts->assignRole(Role::findOrCreate('editor', 'web'));
        $editorPosts->givePermissionTo([AdminPermissions::MANAGE_POSTS, AdminPermissions::USE_AI_ASSISTANT]);

        $editorVideosOnly = User::factory()->create(['is_active' => true]);
        $editorVideosOnly->assignRole(Role::findOrCreate('editor', 'web'));
        $editorVideosOnly->givePermissionTo([AdminPermissions::MANAGE_VIDEOS, AdminPermissions::USE_AI_ASSISTANT]);

        Http::fakeSequence()
            ->push([
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [
                                [
                                    'id' => 'call_post_1',
                                    'type' => 'function',
                                    'function' => [
                                        'name' => 'propose_create_post_draft',
                                        'arguments' => json_encode([
                                            'title' => 'Juara Musabaqah Tahfidz',
                                            'category' => 'umum',
                                            'body_html' => '<p>Alhamdulillah santri Kun Karima meraih juara.</p><script>alert(1)</script>',
                                        ]),
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200)
            ->push([
                'choices' => [
                    [
                        'message' => [
                            'role' => 'assistant',
                            'content' => 'Draf berita sudah disiapkan. Silakan klik Terapkan Perubahan.',
                        ],
                    ],
                ],
            ], 200);

        $chatResponse = $this->actingAs($editorPosts)
            ->postJson(route('admin.assistant.chat'), [
                'message' => 'Buatkan draf berita juara tahfidz',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(1, 'proposals');

        // Database must NOT change before explicit human confirmation.
        $this->assertDatabaseCount('posts', 0);

        $proposalId = $chatResponse->json('proposals.0.id');

        // Different user cannot apply another user's proposal.
        $this->actingAs($editorVideosOnly)
            ->postJson(route('admin.assistant.apply'), ['proposal_id' => $proposalId])
            ->assertStatus(422);

        // Authorized owner applies once -> creates sanitized draft post and logs audit trail.
        $this->actingAs($editorPosts)
            ->postJson(route('admin.assistant.apply'), ['proposal_id' => $proposalId])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $post = Post::query()->firstOrFail();
        $this->assertSame('draft', $post->status);
        $this->assertStringContainsString('meraih juara', $post->body);
        $this->assertStringNotContainsString('<script>', $post->body);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'asisten_ai',
            'causer_id' => $editorPosts->id,
        ]);

        // Re-applying the same proposal_id must fail (atomic one-time token).
        $this->actingAs($editorPosts)
            ->postJson(route('admin.assistant.apply'), ['proposal_id' => $proposalId])
            ->assertStatus(422);
    }

    public function test_ai_assistant_blocks_unauthorized_tool_calls_from_hallucinating_model(): void
    {
        $ai = AiSetting::current();
        $ai->fill([
            'is_enabled' => true,
            'provider_preset' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'model' => 'gpt-4o-mini',
        ]);
        $ai->setPlainApiKey('sk-live-test-key-2222');
        $ai->save();

        $editorVideosOnly = User::factory()->create(['is_active' => true]);
        $editorVideosOnly->assignRole(Role::findOrCreate('editor', 'web'));
        $editorVideosOnly->givePermissionTo([AdminPermissions::MANAGE_VIDEOS, AdminPermissions::USE_AI_ASSISTANT]);

        Http::fakeSequence()
            ->push([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_unauth',
                            'type' => 'function',
                            'function' => [
                                'name' => 'propose_create_post_draft',
                                'arguments' => json_encode([
                                    'title' => 'Tidak Boleh',
                                    'category' => 'umum',
                                    'body_html' => '<p>Konten</p>',
                                ]),
                            ],
                        ]],
                    ],
                ]],
            ], 200)
            ->push([
                'choices' => [[
                    'message' => ['role' => 'assistant', 'content' => 'Maaf, Anda tidak punya izin berita.'],
                ]],
            ], 200);

        $this->actingAs($editorVideosOnly)
            ->postJson(route('admin.assistant.chat'), ['message' => 'Paksa buat berita'])
            ->assertOk()
            ->assertJsonCount(0, 'proposals');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_page_content_changes_are_recorded_in_activity_log(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $this->actingAs($admin)
            ->post(route('admin.pages.portal.update'), [
                'slides' => [
                    [
                        'kicker' => 'Info Uji',
                        'title' => 'Judul Uji Audit',
                        'description' => 'Deskripsi audit content page.',
                        'cta' => 'Cek',
                        'href' => '/psb',
                        'theme' => 'maroon',
                    ],
                ],
            ])
            ->assertRedirect();

        $portal = Page::query()->where('key', 'portal')->firstOrFail();
        $activity = Activity::query()
            ->where('subject_type', Page::class)
            ->where('subject_id', $portal->id)
            ->latest('id')
            ->firstOrFail();

        $changes = $activity->attribute_changes?->toArray() ?? [];
        $this->assertArrayHasKey('content', $changes['attributes'] ?? []);
    }

    public function test_json_requests_receive_json_error_on_419_and_deactivated_account(): void
    {
        Route::post('/_test/json-csrf-expired', function () {
            throw new TokenMismatchException('CSRF token mismatch.');
        })->middleware('web');

        $this->postJson('/_test/json-csrf-expired')
            ->assertStatus(419)
            ->assertJsonPath('ok', false);

        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->assignRole(Role::findOrCreate('superadmin', 'web'));

        $this->actingAs($inactive)
            ->postJson(route('admin.assistant.chat'), ['message' => 'halo'])
            ->assertStatus(403)
            ->assertJsonPath('ok', false);
    }

    public function test_ai_assistant_accepts_news_inline_attachments_long_history_and_new_tools(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('news-inline/sample.webp', 'fake-image');

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        AiSetting::current()->update([
            'is_enabled' => true,
            'provider_preset' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'model' => 'gpt-4o-mini',
            'api_key_encrypted' => Crypt::encryptString('sk-valid-test-key-123456'),
        ]);

        Http::fakeSequence('https://api.openai.com/v1/chat/completions')
            ->push([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'tool_calls' => [
                            [
                                'id' => 'call_inline_post',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'propose_create_post_draft',
                                    'arguments' => json_encode([
                                        'title' => 'Berita Dengan Foto Lampiran',
                                        'category' => 'umum',
                                        'body_html' => '<p>Konten kegiatan pondok.</p>',
                                        'cover_url' => '/storage/news-inline/sample.webp',
                                    ]),
                                ],
                            ],
                            [
                                'id' => 'call_program',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'propose_upsert_program',
                                    'arguments' => json_encode([
                                        'level' => 'SMA IT',
                                        'name' => 'Tahfidz & Sains',
                                        'description' => 'Program unggulan SMA.',
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ]],
            ], 200)
            ->push([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Draf berita dan program sudah disiapkan di kartu pratinjau.',
                    ],
                ]],
            ], 200);

        $longAssistantHistory = str_repeat('a', 3500);

        $chatResponse = $this->actingAs($admin)
            ->postJson(route('admin.assistant.chat'), [
                'message' => 'Buatkan draf berita pakai foto ini dan tambah program SMA IT.',
                'attached_media_url' => '/storage/news-inline/sample.webp',
                'history' => [
                    ['role' => 'assistant', 'content' => $longAssistantHistory],
                ],
            ]);

        $chatResponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(2, 'proposals');

        $postProposalId = $chatResponse->json('proposals.0.id');
        $programProposalId = $chatResponse->json('proposals.1.id');

        $applyPost = $this->actingAs($admin)
            ->postJson(route('admin.assistant.apply'), ['proposal_id' => $postProposalId]);
        $applyPost->assertOk()->assertJsonPath('ok', true);
        $this->assertStringStartsWith('/admin/berita/', (string) $applyPost->json('redirect_url'));

        $this->actingAs($admin)
            ->postJson(route('admin.assistant.apply'), ['proposal_id' => $programProposalId])
            ->assertOk()
            ->assertJsonPath('redirect_url', '/admin/program');

        $this->assertDatabaseHas('posts', [
            'title' => 'Berita Dengan Foto Lampiran',
            'cover' => '/storage/news-inline/sample.webp',
        ]);
        $this->assertDatabaseHas('programs', [
            'level' => 'SMA IT',
            'name' => 'Tahfidz & Sains',
        ]);

        $threadId = $chatResponse->json('thread.id');
        $this->assertNotNull($threadId);

        // Reload halaman Asisten harus memuat ulang riwayat chat & status proposal yang sudah diterapkan.
        $this->actingAs($admin)
            ->get(route('admin.assistant.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('threads', 1)
                ->where('activeThreadId', $threadId)
                ->has('initialMessages', 2)
                ->where('initialMessages.0.role', 'user')
                ->where('initialMessages.0.attachedMediaUrl', '/storage/news-inline/sample.webp')
                ->where('initialMessages.1.role', 'assistant')
                ->where('initialMessages.1.proposals.0.status', 'applied')
                ->where('initialMessages.1.proposals.1.status', 'applied')
                ->where('initialMessages.1.proposals.1.redirect_url', '/admin/program')
            );

        // Parameter ?new=1 membuka obrolan baru tanpa menghapus riwayat sebelumnya.
        $this->actingAs($admin)
            ->get(route('admin.assistant.index', ['new' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('threads', 1)
                ->where('activeThreadId', null)
                ->has('initialMessages', 0)
            );

        // Reset obrolan menghapus riwayat thread tersebut dari database.
        $this->actingAs($admin)
            ->postJson(route('admin.assistant.reset'), ['thread_id' => $threadId])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->actingAs($admin)
            ->get(route('admin.assistant.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('threads', 0)
                ->has('initialMessages', 0)
            );
    }

    public function test_editor_with_only_ai_assistant_permission_can_chat_and_editor_without_it_is_forbidden(): void
    {
        $ai = AiSetting::current();
        $ai->fill([
            'is_enabled' => true,
            'provider_preset' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'model' => 'gpt-4o-mini',
        ]);
        $ai->setPlainApiKey('sk-live-test-key-3333');
        $ai->save();

        $editorPostsOnly = User::factory()->create(['is_active' => true]);
        $editorPostsOnly->assignRole(Role::findOrCreate('editor', 'web'));
        $editorPostsOnly->givePermissionTo(AdminPermissions::MANAGE_POSTS);

        $this->actingAs($editorPostsOnly)->get(route('admin.assistant.index'))->assertForbidden();
        $this->actingAs($editorPostsOnly)
            ->postJson(route('admin.assistant.chat'), ['message' => 'Halo asisten'])
            ->assertForbidden();

        $editorAiOnly = User::factory()->create(['is_active' => true]);
        $editorAiOnly->assignRole(Role::findOrCreate('editor', 'web'));
        $editorAiOnly->givePermissionTo(AdminPermissions::USE_AI_ASSISTANT);

        $this->actingAs($editorAiOnly)->get('/admin/berita')->assertForbidden();
        $this->actingAs($editorAiOnly)->get('/admin/halaman')->assertForbidden();

        $this->actingAs($editorAiOnly)
            ->get(route('admin.assistant.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('allowedModules', 0)
                ->where('permissions.0', AdminPermissions::USE_AI_ASSISTANT)
            );

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => 'Berikut draf pengumuman kegiatan santri yang siap digunakan.',
                    ],
                ]],
            ], 200),
        ]);

        $this->actingAs($editorAiOnly)
            ->postJson(route('admin.assistant.chat'), ['message' => 'Tolong buatkan draf pengumuman kerja bakti santri'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(0, 'proposals');

        Http::assertSent(fn ($request) => ! isset($request->data()['tools']));
    }
}
