<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Video;
use App\Services\HtmlSanitizerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FondasiAuthAndAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('editor', 'web');
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create([
            'password' => 'secret123',
        ]);
        $user->assignRole('editor');

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_active_session_for_deactivated_user_is_logged_out(): void
    {
        $user = User::factory()->inactive()->create();
        $user->assignRole('editor');

        $this->actingAs($user)
            ->get('/admin')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_editor_can_access_admin_dashboard_but_is_forbidden_from_superadmin_routes(): void
    {
        $editor = User::factory()->create();
        $editor->assignRole('editor');

        $this->actingAs($editor);

        $this->get('/admin')->assertStatus(200);
        $this->get('/admin/pengguna')->assertStatus(403);
        $this->get('/admin/log')->assertStatus(403);
        $this->get('/admin/pengaturan')->assertStatus(403);
    }

    public function test_superadmin_can_access_all_admin_routes(): void
    {
        $superadmin = User::factory()->create();
        $superadmin->assignRole('superadmin');

        $this->actingAs($superadmin);

        $this->get('/admin')->assertStatus(200);
        $this->get('/admin/pengguna')->assertStatus(200);
        $this->get('/admin/log')->assertStatus(200);
        $this->get('/admin/pengaturan')->assertStatus(200);
    }

    public function test_ssr_is_disabled_on_admin_and_login_but_enabled_on_public_routes(): void
    {
        config(['inertia.ssr.enabled' => true]);
        $this->get('/')->assertStatus(200);
        $this->assertTrue(config('inertia.ssr.enabled'));

        config(['inertia.ssr.enabled' => true]);
        $this->get('/login')->assertStatus(200);
        $this->assertFalse(config('inertia.ssr.enabled'));

        $superadmin = User::factory()->create();
        $superadmin->assignRole('superadmin');
        config(['inertia.ssr.enabled' => true]);
        $this->actingAs($superadmin)->get('/admin')->assertStatus(200);
        $this->assertFalse(config('inertia.ssr.enabled'));
    }

    public function test_html_sanitizer_strips_unsafe_scripts_and_preserves_safe_content(): void
    {
        $sanitizer = app(HtmlSanitizerService::class);

        $dirty = '<p>Pengumuman <strong onclick="alert(1)">Penting</strong></p><script>alert("xss")</script><img src="/storage/news/foto.webp" alt="Kegiatan"><a href="https://kunkarima.id">Tautan</a>';
        $clean = $sanitizer->clean($dirty);

        $this->assertStringNotContainsString('<script>', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringContainsString('<p>Pengumuman <strong>Penting</strong></p>', $clean);
        $this->assertStringContainsString('/storage/news/foto.webp', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
    }

    public function test_video_model_extracts_youtube_id_and_thumbnail(): void
    {
        $watch = new Video(['youtube_url' => 'https://www.youtube.com/watch?v=abc123DEF45']);
        $short = new Video(['youtube_url' => 'https://youtu.be/xyz987UVW12?si=test']);
        $shorts = new Video(['youtube_url' => 'https://www.youtube.com/shorts/qrs456TUV78']);

        $this->assertSame('abc123DEF45', $watch->youtubeId());
        $this->assertSame('https://i.ytimg.com/vi/abc123DEF45/hqdefault.jpg', $watch->thumbnailUrl());
        $this->assertSame('xyz987UVW12', $short->youtubeId());
        $this->assertSame('qrs456TUV78', $shorts->youtubeId());
    }
}
