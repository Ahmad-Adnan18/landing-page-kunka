<?php

namespace Tests\Feature;

use App\Models\DonationProgram;
use App\Models\Post;
use App\Models\Program;
use App\Models\PsbPeriod;
use App\Models\User;
use App\Models\Video;
use App\Support\AdminPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminContentModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        AdminPermissions::ensureExist();
        Role::findOrCreate('superadmin', 'web');
        Role::findOrCreate('editor', 'web');

        $this->superadmin = User::factory()->create();
        $this->superadmin->assignRole('superadmin');

        $this->editor = User::factory()->create();
        $this->editor->assignRole('editor');
        $this->editor->syncPermissions(AdminPermissions::keys());
    }

    public function test_inline_media_upload_converts_image_to_webp(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->editor)->postJson('/admin/media/upload', [
            'image' => UploadedFile::fake()->image('kegiatan.jpg', 1200, 800),
        ]);

        $response->assertOk()->assertJsonStructure(['path', 'url']);
        $path = $response->json('path');
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_editor_can_edit_donation_text_but_cannot_modify_targets_or_delete(): void
    {
        $donation = DonationProgram::query()->create([
            'title' => 'Wakaf Masjid',
            'description' => 'Deskripsi awal',
            'target_type' => DonationProgram::TARGET_WHATSAPP,
            'wa_number' => '6281234567890',
            'wa_message' => 'Salam donasi',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($this->editor);

        $this->post('/admin/donasi', [
            'title' => 'Baru',
            'target_type' => 'web',
            'target_url' => 'https://donasi.example.com',
            'is_active' => true,
            'sort_order' => 1,
        ])->assertStatus(403);

        $this->delete("/admin/donasi/{$donation->id}")->assertStatus(403);

        $this->post("/admin/donasi/{$donation->id}", [
            'title' => 'Wakaf Masjid Baru',
            'description' => 'Teks diperbarui oleh editor',
            'wa_number' => '6289999999999',
            'is_active' => true,
            'sort_order' => 1,
        ])->assertStatus(403);

        $this->post("/admin/donasi/{$donation->id}", [
            'title' => 'Wakaf Masjid Baru',
            'description' => 'Teks diperbarui oleh editor',
            'is_active' => true,
            'sort_order' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $donation->refresh();
        $this->assertSame('Wakaf Masjid Baru', $donation->title);
        $this->assertSame('6281234567890', $donation->wa_number);
    }

    public function test_posts_enforce_unique_slug_sanitized_body_featured_confirmation_and_draft_delete_rule(): void
    {
        Storage::fake('public');

        $featured = [];
        for ($i = 1; $i <= 3; $i++) {
            $featured[] = Post::query()->create([
                'user_id' => $this->superadmin->id,
                'title' => "Unggulan {$i}",
                'slug' => "unggulan-{$i}",
                'body' => '<p>Isi</p>',
                'category' => 'umum',
                'is_featured' => true,
                'status' => Post::STATUS_PUBLISHED,
                'published_at' => now(),
            ]);
        }

        $this->actingAs($this->editor);

        $this->post('/admin/berita', [
            'title' => 'Berita Keempat',
            'body' => '<p>Aman</p><script>alert(1)</script>',
            'category' => 'umum',
            'is_featured' => true,
            'status' => Post::STATUS_PUBLISHED,
        ])->assertSessionHasErrors('is_featured');

        $this->post('/admin/berita', [
            'title' => 'Berita Keempat',
            'body' => '<p>Aman</p><script>alert(1)</script>',
            'cover' => UploadedFile::fake()->image('cover.png', 1000, 600),
            'category' => 'wali_santri',
            'is_featured' => true,
            'replace_featured_id' => $featured[0]->id,
            'status' => Post::STATUS_PUBLISHED,
        ])->assertRedirect(route('admin.posts.index'));

        $this->assertFalse($featured[0]->fresh()->is_featured);
        $fourth = Post::where('slug', 'berita-keempat')->firstOrFail();
        $this->assertTrue($fourth->is_featured);
        $this->assertStringNotContainsString('<script>', $fourth->body);
        $this->assertStringEndsWith('.webp', (string) $fourth->cover);

        // Editor cannot delete published post
        $this->delete("/admin/berita/{$fourth->id}")->assertStatus(403);

        // Editor can create & delete draft post
        $this->post('/admin/berita', [
            'title' => 'Berita Keempat',
            'body' => '<p>Draf</p>',
            'category' => 'alumni',
            'is_featured' => false,
            'status' => Post::STATUS_DRAFT,
        ])->assertRedirect(route('admin.posts.index'));

        $draft = Post::where('slug', 'berita-keempat-2')->firstOrFail();
        $this->delete("/admin/berita/{$draft->id}")->assertRedirect();
        $this->assertDatabaseMissing('posts', ['id' => $draft->id]);

        // Superadmin can delete published post
        $this->actingAs($this->superadmin)
            ->delete("/admin/berita/{$fourth->id}")
            ->assertRedirect();
        $this->assertDatabaseMissing('posts', ['id' => $fourth->id]);
    }

    public function test_programs_and_general_plus_per_jenjang_schedules_work(): void
    {
        $this->actingAs($this->editor);

        $this->post('/admin/program', [
            'name' => 'Tahfidz Putra',
            'level' => 'MA',
            'description' => 'Program unggulan tahfidz',
            'daily_activities' => 'Setoran pagi & sore',
            'sort_order' => 1,
            'is_active' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $program = Program::firstOrFail();

        $this->post('/admin/program/jadwal', [
            'program_id' => null,
            'time_range' => '04.00 - 05.00',
            'activity' => 'Shalat Subuh Berjamaah',
            'sort_order' => 1,
        ])->assertRedirect();

        $this->post('/admin/program/jadwal', [
            'program_id' => $program->id,
            'time_range' => '16.00 - 17.00',
            'activity' => 'Murojaah Khusus MA',
            'sort_order' => 2,
        ])->assertRedirect();

        $this->assertDatabaseHas('daily_schedules', ['program_id' => null, 'activity' => 'Shalat Subuh Berjamaah']);
        $this->assertDatabaseHas('daily_schedules', ['program_id' => $program->id, 'activity' => 'Murojaah Khusus MA']);
    }

    public function test_psb_period_uploads_brochure_pdf_and_toggles_single_active_period(): void
    {
        Storage::fake('public');

        $old = PsbPeriod::query()->create([
            'year' => '2026/2027',
            'is_active' => true,
            'is_open' => false,
            'show_banner' => false,
        ]);

        $this->actingAs($this->editor)->post('/admin/psb/periode', [
            'year' => '2027/2028',
            'is_active' => true,
            'is_open' => true,
            'show_banner' => true,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 1200, 500),
            'brochure' => UploadedFile::fake()->create('brosur.pdf', 1024, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertFalse($old->fresh()->is_active);
        $new = PsbPeriod::where('year', '2027/2028')->firstOrFail();
        $this->assertTrue($new->is_active);
        $this->assertStringEndsWith('.webp', (string) $new->banner_image);
        $this->assertStringEndsWith('.pdf', (string) $new->brochure_path);
    }

    public function test_video_validates_youtube_url_and_editor_delete_rule(): void
    {
        $this->actingAs($this->editor);

        $this->post('/admin/video', [
            'title' => 'Invalid Video',
            'youtube_url' => 'https://vimeo.com/123456',
            'sort_order' => 1,
            'is_visible' => true,
        ])->assertSessionHasErrors('youtube_url');

        $this->post('/admin/video', [
            'title' => 'Valid Video',
            'youtube_url' => 'https://youtu.be/abc123DEF45',
            'sort_order' => 1,
            'is_visible' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $video = Video::firstOrFail();

        $this->delete("/admin/video/{$video->id}")->assertStatus(403);

        $this->put("/admin/video/{$video->id}", [
            'title' => 'Valid Video',
            'youtube_url' => 'https://youtu.be/abc123DEF45',
            'sort_order' => 1,
            'is_visible' => false,
        ])->assertRedirect();

        $this->delete("/admin/video/{$video->id}")->assertRedirect();
        $this->assertDatabaseMissing('videos', ['id' => $video->id]);
    }
}
