<?php

namespace Tests\Feature;

use App\Models\DailySchedule;
use App\Models\DonationProgram;
use App\Models\Faq;
use App\Models\Page;
use App\Models\Post;
use App\Models\Program;
use App\Models\PsbPeriod;
use App\Models\Setting;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PublicPagesAndSeoTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->author = User::factory()->create(['name' => 'Ustadz Penulis']);
        Setting::setValue('site_name', 'Pondok Pesantren Kun Karima');
        Setting::setValue('wa_psb_number', '6281234567890');
        Setting::setValue('wa_psb_message', 'Assalamualaikum PSB');
    }

    public function test_home_page_renders_with_hero_psb_banner_programs_donations_posts_and_videos(): void
    {
        Page::query()->create([
            'key' => 'hero',
            'title' => 'Pondok Pesantren Kun Karima',
            'content' => ['arabic_title' => 'معهد كن كريما الإسلامي', 'subtitle' => 'Generasi Qurani', 'cta_label' => 'Daftar', 'highlights' => ['Tahfidz']],
        ]);
        PsbPeriod::query()->create([
            'year' => '2027/2028',
            'is_active' => true,
            'is_open' => true,
            'show_banner' => true,
        ]);
        Program::query()->create(['name' => 'SMP IT', 'level' => 'SMP', 'sort_order' => 1, 'is_active' => true]);
        DailySchedule::query()->create(['program_id' => null, 'time_range' => '04.00 - 05.00', 'activity' => 'Subuh Berjamaah', 'sort_order' => 1]);
        Faq::query()->create(['question' => 'Kapan pendaftaran?', 'answer' => 'Mulai Januari.', 'sort_order' => 1]);
        DonationProgram::query()->create([
            'title' => 'Wakaf Asrama',
            'target_type' => 'web',
            'target_url' => 'https://donasi.kunkarima.id',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        Post::query()->create([
            'user_id' => $this->author->id,
            'title' => 'Berita Terbit',
            'slug' => 'berita-terbit',
            'body' => '<p>Konten berita terbit</p>',
            'category' => 'umum',
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
        Video::query()->create([
            'title' => 'Profil Santri',
            'youtube_url' => 'https://youtu.be/abc123DEF45',
            'sort_order' => 1,
            'is_visible' => true,
        ]);

        $this->get('/')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/Home')
                ->where('hero.title', 'Pondok Pesantren Kun Karima')
                ->where('hero.content.arabic_title', 'معهد كن كريما الإسلامي')
                ->where('psb.show_banner', true)
                ->has('programs', 1)
                ->has('generalSchedules', 1)
                ->has('faqs', 1)
                ->has('donations', 1)
                ->has('latestPosts', 1)
                ->has('videos', 1)
            );
    }

    public function test_all_public_routes_return_ok_and_hide_draft_posts(): void
    {
        Page::query()->create([
            'key' => 'profil',
            'title' => 'Profil Kun Karima',
            'content' => ['history' => 'Sejarah singkat', 'vision' => '', 'missions' => [], 'caretakers' => [], 'legality' => ''],
        ]);
        $program = Program::query()->create(['name' => 'SMA', 'level' => 'SMA', 'sort_order' => 1, 'is_active' => true]);
        DailySchedule::query()->create(['program_id' => null, 'time_range' => '04.00 - 05.00', 'activity' => 'Subuh', 'sort_order' => 1]);
        DailySchedule::query()->create(['program_id' => $program->id, 'time_range' => '16.00 - 17.00', 'activity' => 'Tahfidz SMA', 'sort_order' => 1]);

        PsbPeriod::query()->create([
            'year' => '2027/2028',
            'is_active' => true,
            'is_open' => false,
            'show_banner' => false,
            'brochure_path' => '/storage/brochures/psb.pdf',
        ]);
        Faq::query()->create(['question' => 'Kapan buka?', 'answer' => 'Januari', 'sort_order' => 1]);
        DonationProgram::query()->create([
            'title' => 'Infaq Pendidikan',
            'target_type' => 'whatsapp',
            'wa_number' => '6281234567890',
            'wa_message' => 'Mohon info infaq',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $published = Post::query()->create([
            'user_id' => $this->author->id,
            'title' => 'Pengumuman Wali Santri',
            'slug' => 'pengumuman-wali-santri',
            'excerpt' => 'Ringkasan pengumuman resmi.',
            'body' => '<p>Isi pengumuman resmi.</p>',
            'cover' => '/storage/posts/cover.webp',
            'category' => 'wali_santri',
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        $draft = Post::query()->create([
            'user_id' => $this->author->id,
            'title' => 'Draf Rahasia',
            'slug' => 'draf-rahasia',
            'body' => '<p>Belum boleh tayang</p>',
            'category' => 'umum',
            'status' => Post::STATUS_DRAFT,
        ]);

        $this->get('/profil')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('public/Profil'));
        $this->get('/program')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('public/Program')->has('generalSchedules', 1));
        $this->get('/psb')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('public/Psb')->where('psb.is_open', false));
        $this->get('/donasi')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('public/Donasi')->has('donations', 1));
        $this->get('/kontak')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('public/Kontak'));

        $this->get('/berita?kategori=wali_santri')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $p) => $p->component('public/BeritaIndex')->has('posts.data', 1));

        $detailResponse = $this->get("/berita/{$published->slug}")->assertStatus(200);
        $detailResponse->assertSee('og:title', false);
        $detailResponse->assertSee('Pengumuman Wali Santri', false);
        $detailResponse->assertSee('/storage/posts/cover.webp', false);

        $this->get("/berita/{$draft->slug}")->assertStatus(404);

        $sitemapResponse = $this->get('/sitemap.xml')->assertStatus(200);
        $sitemapResponse->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $sitemapResponse->assertSee($published->slug, false);
        $sitemapResponse->assertDontSee($draft->slug, false);
    }

    public function test_hero_carousel_supports_png_cutout_and_cover_slides_and_cleans_up_deleted_files(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $this->actingAs($admin)
            ->post(route('admin.pages.hero.update'), [
                'arabic_title' => 'معهد كن كريما الإسلامي',
                'title' => 'Pondok Pesantren Kun Karima',
                'subtitle' => 'Pendidikan Islam Terpadu',
                'cta_label' => 'Daftar Santri Baru',
                'slides' => [
                    ['title' => 'Pimpinan Pondok', 'subtitle' => 'Pengasuh Utama', 'layout' => 'cutout'],
                    ['title' => 'Gedung Asrama', 'subtitle' => 'Kampus Terpadu', 'layout' => 'cover'],
                ],
                'slide_images' => [
                    0 => UploadedFile::fake()->image('pimpinan.png', 400, 600),
                    1 => UploadedFile::fake()->image('gedung.jpg', 1200, 700),
                ],
            ])
            ->assertRedirect();

        $hero = Page::query()->where('key', 'hero')->firstOrFail();
        $slides = $hero->content['slides'] ?? [];
        $this->assertCount(2, $slides);
        $this->assertStringEndsWith('.png', $slides[0]['image']);
        $this->assertStringEndsWith('.webp', $slides[1]['image']);
        $this->assertSame('cutout', $slides[0]['layout']);
        $this->assertSame('cover', $slides[1]['layout']);

        $pngRelative = ltrim(substr($slides[0]['image'], strlen('/storage/')), '/');
        $webpRelative = ltrim(substr($slides[1]['image'], strlen('/storage/')), '/');
        Storage::disk('public')->assertExists($pngRelative);
        Storage::disk('public')->assertExists($webpRelative);

        $this->get('/')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/Home')
                ->has('hero.content.slides', 2)
                ->where('hero.content.slides.0.layout', 'cutout')
                ->where('hero.content.slides.1.layout', 'cover')
            );

        // Hapus slide kedua dan pastikan file lamanya ikut terhapus.
        $this->actingAs($admin)
            ->post(route('admin.pages.hero.update'), [
                'arabic_title' => 'معهد كن كريما الإسلامي',
                'title' => 'Pondok Pesantren Kun Karima',
                'subtitle' => 'Pendidikan Islam Terpadu',
                'cta_label' => 'Daftar Santri Baru',
                'slides' => [
                    ['title' => 'Pimpinan Pondok', 'subtitle' => 'Pengasuh Utama', 'layout' => 'cutout', 'image' => $slides[0]['image']],
                ],
            ])
            ->assertRedirect();

        Storage::disk('public')->assertExists($pngRelative);
        Storage::disk('public')->assertMissing($webpRelative);
    }

    public function test_profil_page_image_update_replaces_old_file_cleanly(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $this->actingAs($admin)
            ->post(route('admin.pages.profil.update'), [
                'title' => 'Profil Pondok Pesantren Kun Karima',
                'history' => 'Sejarah pondok',
                'vision' => 'Visi pondok',
                'image' => UploadedFile::fake()->image('profil-1.jpg', 1200, 700),
            ])
            ->assertRedirect();

        $profil = Page::query()->where('key', 'profil')->firstOrFail();
        $firstImage = (string) $profil->image;
        $firstRelative = ltrim(substr($firstImage, strlen('/storage/')), '/');
        Storage::disk('public')->assertExists($firstRelative);

        // Ganti foto dengan PNG transparan dan pastikan file lama terhapus.
        $this->actingAs($admin)
            ->post(route('admin.pages.profil.update'), [
                'title' => 'Profil Pondok Pesantren Kun Karima',
                'history' => 'Sejarah pondok',
                'vision' => 'Visi pondok',
                'image' => UploadedFile::fake()->image('profil-2.png', 1000, 800),
            ])
            ->assertRedirect();

        $profil->refresh();
        $secondImage = (string) $profil->image;
        $this->assertStringEndsWith('.png', $secondImage);
        $secondRelative = ltrim(substr($secondImage, strlen('/storage/')), '/');
        Storage::disk('public')->assertMissing($firstRelative);
        Storage::disk('public')->assertExists($secondRelative);
    }

    public function test_inertia_419_and_413_exceptions_redirect_cleanly_instead_of_html_modal(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        \Illuminate\Support\Facades\Route::post('/_test/csrf-expired', function () {
            throw new \Illuminate\Session\TokenMismatchException('CSRF token mismatch.');
        })->middleware('web');

        \Illuminate\Support\Facades\Route::post('/_test/post-too-large', function () {
            throw new \Illuminate\Http\Exceptions\PostTooLargeException('Post too large.');
        })->middleware('web');

        $this->actingAs($admin)
            ->from('/admin/halaman')
            ->withHeaders(['X-Inertia' => 'true'])
            ->post('/_test/csrf-expired')
            ->assertRedirect('/admin/halaman')
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->from('/admin/halaman')
            ->withHeaders(['X-Inertia' => 'true'])
            ->post('/_test/post-too-large')
            ->assertRedirect('/admin/halaman')
            ->assertSessionHasErrors('image');
    }

    public function test_header_portal_admin_visibility_depends_on_authenticated_admin_session(): void
    {
        $guestResponse = $this->get('/');
        $guestResponse->assertOk();
        $guestResponse->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', null)
        );
        $this->assertStringNotContainsString('>Portal Admin<', $guestResponse->getContent());

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $adminResponse = $this->actingAs($admin)->get('/');
        $adminResponse->assertOk();
        $adminResponse->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.is_active', true)
            ->where('auth.user.roles', ['superadmin'])
        );
    }

    public function test_admin_can_manage_portal_slider_cards_and_validates_links(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate('superadmin', 'web'));

        $this->actingAs($admin)
            ->get('/admin/halaman')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('defaultPortalSlides', 3)
                ->has('portal')
            );

        $this->actingAs($admin)
            ->from('/admin/halaman')
            ->post(route('admin.pages.portal.update'), [
                'slides' => [
                    [
                        'kicker' => 'Info Tidak Aman',
                        'title' => 'Tautan Bahaya',
                        'description' => 'Tidak boleh lewat',
                        'cta' => 'Klik',
                        'href' => 'javascript:alert(1)',
                        'theme' => 'maroon',
                    ],
                ],
            ])
            ->assertRedirect('/admin/halaman')
            ->assertSessionHasErrors('slides.0.href');

        $this->actingAs($admin)
            ->post(route('admin.pages.portal.update'), [
                'slides' => [
                    [
                        'kicker' => 'Kabar Terbaru',
                        'title' => 'Beasiswa Tahfiz 2027',
                        'description' => 'Program beasiswa penuh bagi penghafal Al-Quran.',
                        'cta' => 'Cek Syarat',
                        'href' => '/psb',
                        'theme' => 'gold',
                    ],
                    [
                        'kicker' => 'Konsultasi Langsung',
                        'title' => 'Tanya Admin Via WhatsApp',
                        'description' => 'Hubungi panitia setiap hari kerja.',
                        'cta' => 'Chat Sekarang',
                        'href' => 'https://wa.me/6281234567890',
                        'theme' => 'emerald',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('portalSlides', 2)
                ->where('portalSlides.0.title', 'Beasiswa Tahfiz 2027')
                ->where('portalSlides.0.theme', 'gold')
                ->where('portalSlides.1.href', 'https://wa.me/6281234567890')
            );
    }
}
