<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pwa_manifest_service_worker_and_offline_view_are_scoped_to_admin(): void
    {
        $manifest = $this->get('/admin/manifest.webmanifest');
        $manifest->assertOk();
        $this->assertStringContainsString('application/manifest+json', (string) $manifest->headers->get('Content-Type'));
        $manifest
            ->assertJsonPath('start_url', '/admin/login')
            ->assertJsonPath('scope', '/admin')
            ->assertJsonPath('display', 'standalone');

        foreach (['pwa/icon-192.png', 'pwa/icon-512.png', 'pwa/icon-maskable-512.png', 'pwa/apple-touch-icon.png'] as $asset) {
            $this->assertFileExists(public_path($asset));
        }

        $sw = $this->get('/admin/sw.js');
        $sw->assertOk();
        $this->assertStringContainsString('application/javascript', (string) $sw->headers->get('Content-Type'));
        $this->assertSame('/admin', $sw->headers->get('Service-Worker-Allowed'));
        $this->assertStringContainsString('no-store', (string) $sw->headers->get('Cache-Control'));
        $this->assertStringContainsString('/admin/offline', $sw->getContent());

        $this->get('/admin/offline')
            ->assertOk()
            ->assertSee('Koneksi Internet Terputus');
    }

    public function test_pwa_manifest_is_rendered_only_on_admin_pages_and_not_public_pages(): void
    {
        $publicResponse = $this->get('/');
        $publicResponse->assertOk();
        $this->assertStringNotContainsString('/admin/manifest.webmanifest', $publicResponse->getContent());
        $this->assertStringNotContainsString('apple-mobile-web-app-capable', $publicResponse->getContent());

        $loginResponse = $this->get('/login');
        $loginResponse->assertOk();
        $this->assertStringNotContainsString('/admin/manifest.webmanifest', $loginResponse->getContent());

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $adminResponse = $this->actingAs($admin)->get('/admin');
        $adminResponse->assertOk();
        $this->assertStringContainsString('/admin/manifest.webmanifest', $adminResponse->getContent());
        $this->assertStringContainsString('/pwa/apple-touch-icon.png', $adminResponse->getContent());
    }

    public function test_pwa_guest_and_logout_flow_stay_inside_admin_scope(): void
    {
        $this->get('/admin?pwa=1')->assertRedirect('/admin/login');
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('/admin/manifest.webmanifest');

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect('/admin?pwa=1');

        // Opening PWA start_url (/admin/login) while already authenticated jumps straight to /admin (never landing page).
        $this->actingAs($admin)
            ->get('/admin/login')
            ->assertRedirect('/admin');

        $this->actingAs($admin)
            ->withUnencryptedCookie('kunka_admin_pwa', '1')
            ->post('/logout')
            ->assertRedirect('/admin/login');

        $this->actingAs($admin)
            ->post('/admin/logout')
            ->assertRedirect('/admin/login');
    }

    public function test_mobile_menu_page_renders_for_superadmin_and_editor(): void
    {
        $this->get('/admin/menu')->assertRedirect('/login');

        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('editor', 'web');

        $superadmin = User::factory()->create(['is_active' => true]);
        $superadmin->assignRole('superadmin');

        $this->actingAs($superadmin)
            ->get('/admin/menu')
            ->assertOk()
            ->assertSee('admin\/Menu');

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole('editor');

        $this->actingAs($editor)
            ->get('/admin/menu')
            ->assertOk()
            ->assertSee('admin\/Menu');
    }
}
