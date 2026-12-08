<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminSuperadminModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('editor', 'web');

        $this->superadmin = User::factory()->create();
        $this->superadmin->assignRole('superadmin');

        $this->editor = User::factory()->create();
        $this->editor->assignRole('editor');
    }

    public function test_superadmin_can_update_settings_and_upload_webp_logo(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->superadmin)->post('/admin/pengaturan', [
            'site_name' => 'Pondok Pesantren Kun Karima',
            'site_tagline' => 'Generasi Qurani',
            'site_logo' => UploadedFile::fake()->image('logo.png', 400, 400),
            'wa_psb_number' => '6281234567890',
            'wa_psb_message' => 'Assalamualaikum PSB',
            'address' => 'Jl. Kun Karima No. 1',
            'maps_link_url' => 'https://maps.google.com/?q=kun+karima',
            'maps_embed_url' => 'https://www.google.com/maps/embed?pb=test',
            'umami_website_id' => 'abc-123',
            'umami_script_url' => 'https://analytics.kunkarima.id/script.js',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $this->assertSame('6281234567890', Setting::getValue('wa_psb_number'));
        $logoUrl = Setting::getValue('site_logo');
        $this->assertStringEndsWith('.webp', (string) $logoUrl);
    }

    public function test_settings_validation_enforces_whatsapp_and_https_rules(): void
    {
        $response = $this->actingAs($this->superadmin)->post('/admin/pengaturan', [
            'site_name' => 'Kun Karima',
            'wa_psb_number' => '08123456789',
            'maps_link_url' => 'http://maps.google.com',
        ]);

        $response->assertSessionHasErrors(['wa_psb_number', 'maps_link_url']);
    }

    public function test_superadmin_can_manage_users_but_cannot_deactivate_self(): void
    {
        $this->actingAs($this->superadmin);

        $this->post('/admin/pengguna', [
            'name' => 'Editor Baru',
            'email' => 'baru@kunkarima.id',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'editor',
            'permissions' => [AdminPermissions::MANAGE_PSB, AdminPermissions::MANAGE_POSTS],
            'is_active' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $created = User::where('email', 'baru@kunkarima.id')->firstOrFail();
        $this->assertTrue($created->hasRole('editor'));
        $this->assertTrue($created->hasPermissionTo(AdminPermissions::MANAGE_PSB));
        $this->assertFalse($created->hasPermissionTo(AdminPermissions::MANAGE_PROGRAMS));

        $this->put("/admin/pengguna/{$this->superadmin->id}", [
            'name' => $this->superadmin->name,
            'email' => $this->superadmin->email,
            'role' => 'superadmin',
            'is_active' => false,
        ])->assertSessionHasErrors('is_active');

        $this->delete("/admin/pengguna/{$created->id}")->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $created->id]);
    }

    public function test_restricted_editor_can_only_access_assigned_module_routes(): void
    {
        AdminPermissions::ensureExist();

        $limitedEditor = User::factory()->create();
        $limitedEditor->assignRole('editor');
        $limitedEditor->syncPermissions([AdminPermissions::MANAGE_PSB, AdminPermissions::MANAGE_POSTS]);

        $this->actingAs($limitedEditor);

        $this->get('/admin')->assertStatus(200);
        $this->get('/admin/psb')->assertStatus(200);
        $this->get('/admin/berita')->assertStatus(200);

        $this->get('/admin/halaman')->assertStatus(403);
        $this->get('/admin/program')->assertStatus(403);
        $this->get('/admin/donasi')->assertStatus(403);
        $this->get('/admin/video')->assertStatus(403);
        $this->get('/admin/asisten')->assertStatus(403);

        $this->actingAs($this->superadmin);
        $this->get('/admin/pengguna')
            ->assertStatus(200)
            ->assertSee(AdminPermissions::USE_AI_ASSISTANT);

        $this->post('/admin/pengguna', [
            'name' => 'Editor Khusus AI',
            'email' => 'aionly@kunkarima.id',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'editor',
            'permissions' => [AdminPermissions::USE_AI_ASSISTANT],
            'is_active' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $aiOnlyEditor = User::where('email', 'aionly@kunkarima.id')->firstOrFail();
        $this->assertTrue($aiOnlyEditor->hasPermissionTo(AdminPermissions::USE_AI_ASSISTANT));
        $this->actingAs($aiOnlyEditor);
        $this->get('/admin/asisten')->assertStatus(200);
        $this->get('/admin/berita')->assertStatus(403);

        $this->actingAs($this->superadmin);
        $this->get('/admin/halaman')->assertStatus(200);
        $this->get('/admin/program')->assertStatus(200);
        $this->get('/admin/donasi')->assertStatus(200);
        $this->get('/admin/video')->assertStatus(200);
    }

    public function test_creating_editor_requires_at_least_one_module_permission(): void
    {
        $this->actingAs($this->superadmin)
            ->post('/admin/pengguna', [
                'name' => 'Editor Kosong',
                'email' => 'kosong@kunkarima.id',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'editor',
                'permissions' => [],
                'is_active' => true,
            ])
            ->assertSessionHasErrors('permissions');
    }

    public function test_editor_is_forbidden_from_all_superadmin_endpoints(): void
    {
        $this->actingAs($this->editor);

        $this->get('/admin/pengaturan')->assertStatus(403);
        $this->post('/admin/pengaturan', ['site_name' => 'X', 'wa_psb_number' => '6281234567890'])->assertStatus(403);
        $this->get('/admin/pengguna')->assertStatus(403);
        $this->post('/admin/pengguna', [])->assertStatus(403);
        $this->get('/admin/log')->assertStatus(403);
    }
}
