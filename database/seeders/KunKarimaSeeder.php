<?php

namespace Database\Seeders;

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
use App\Support\AdminPermissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds initial roles, accounts, settings, and placeholder P0 content for Kun Karima.
 */
class KunKarimaSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AdminPermissions::ensureExist();

        $superadminRole = Role::findOrCreate('superadmin', 'web');
        $editorRole = Role::findOrCreate('editor', 'web');

        $superadmin = User::query()->firstOrCreate(
            ['email' => 'superadmin@kunkarima.id'],
            [
                'name' => 'Superadmin Kun Karima',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_active' => true,
            ],
        );
        $superadmin->syncRoles([$superadminRole]);

        $editor = User::query()->firstOrCreate(
            ['email' => 'editor@kunkarima.id'],
            [
                'name' => 'Editor Konten',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_active' => true,
            ],
        );
        $editor->syncRoles([$editorRole]);
        $editor->syncPermissions(AdminPermissions::keys());

        $defaultSettings = [
            'site_name' => 'Pondok Pesantren Kun Karima',
            'site_tagline' => 'Membentuk Generasi Qurani, Berakhlak Mulia, dan Mandiri',
            'site_logo' => '/images/logo-kun-karima.png',
            'wa_psb_number' => '6281234567890',
            'wa_psb_message' => 'Assalamualaikum Admin PSB Kun Karima, saya ingin bertanya informasi pendaftaran santri baru.',
            'address' => 'Jl. Raya Pondok Pesantren Kun Karima (Mohon lengkapi alamat resmi)',
            'maps_embed_url' => '',
            'maps_link_url' => '',
            'instagram_url' => '',
            'youtube_url' => '',
            'facebook_url' => '',
            'umami_website_id' => '',
            'umami_script_url' => '',
            'ga4_measurement_id' => '',
        ];

        foreach ($defaultSettings as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }

        Page::query()->firstOrCreate(
            ['key' => 'hero'],
            [
                'title' => 'Pondok Pesantren Kun Karima',
                'content' => [
                    'arabic_title' => 'معهد كن كريما الإسلامي',
                    'subtitle' => 'Pendidikan Islam Terpadu berbasis Al-Quran, Akhlak, dan Sains',
                    'highlights' => [
                        'Tahfidz Al-Quran Terbimbing',
                        'Kurikulum Pesantren & Nasional Terpadu',
                        'Pembinaan Karakter & Kemandirian Santri',
                    ],
                    'cta_label' => 'Daftar Santri Baru',
                ],
                'image' => null,
            ],
        );

        Page::query()->firstOrCreate(
            ['key' => 'profil'],
            [
                'title' => 'Profil Pondok Pesantren Kun Karima',
                'content' => [
                    'history' => 'Pondok Pesantren Kun Karima hadir untuk membina generasi Muslim yang cinta Al-Quran, kokoh akidahnya, santun akhlaknya, dan siap berkontribusi bagi umat.',
                    'vision' => 'Menjadi lembaga pendidikan pesantren unggul dalam mencetak kader ulama dan cendekiawan yang berakhlakul karimah.',
                    'missions' => [
                        'Menyelenggarakan pendidikan Al-Quran dan ilmu syar\'i secara mendalam.',
                        'Mengintegrasikan kurikulum kepesantrenan dengan ilmu pengetahuan umum.',
                        'Membiasakan adab, kedisiplinan, dan kemandirian dalam keseharian santri.',
                    ],
                    'caretakers' => [
                        [
                            'name' => 'Pimpinan Pondok (Contoh)',
                            'role' => 'Pengasuh Pondok Pesantren',
                            'bio' => 'Profil lengkap pengasuh dapat diperbarui melalui panel admin.',
                            'photo' => null,
                        ],
                    ],
                    'legality' => 'Terdaftar resmi di Kementerian Agama RI (Lengkapi nomor NSPP/izin operasional di panel admin).',
                ],
                'image' => null,
            ],
        );

        if (Program::query()->count() === 0) {
            $smp = Program::query()->create([
                'name' => 'SMP Islam Terpadu Kun Karima',
                'level' => 'SMP / MTs',
                'description' => 'Program pendidikan menengah pertama yang memadukan tahfidz Al-Quran, dasar-dasar ilmu syar\'i, dan kurikulum nasional.',
                'daily_activities' => 'Qiyamullail, Tahfidz Subuh, Sekolah Formal, Kajian Kitab Dasar, dan Ekstrakurikuler.',
                'sort_order' => 1,
                'is_active' => true,
            ]);

            $sma = Program::query()->create([
                'name' => 'SMA / MA Kun Karima',
                'level' => 'SMA / MA',
                'description' => 'Program pendidikan menengah atas berfokus pada pemantapan hafalan, penguasaan bahasa Arab & Inggris, serta persiapan studi lanjut.',
                'daily_activities' => 'Tahfidz Lanjutan, Pembelajaran Akademik, Praktik Dakwah, dan Organisasi Santri.',
                'sort_order' => 2,
                'is_active' => true,
            ]);

            DailySchedule::query()->insert([
                ['program_id' => null, 'time_range' => '03.30 - 05.30', 'activity' => 'Qiyamullail, Subuh & Halaqah Tahfidz', 'description' => 'Jadwal umum seluruh santri Kun Karima', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
                ['program_id' => null, 'time_range' => '07.00 - 13.30', 'activity' => 'Kegiatan Belajar Mengajar Formal', 'description' => 'Sesuai jenjang pendidikan masing-masing', 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
                ['program_id' => null, 'time_range' => '18.00 - 21.00', 'activity' => 'Maghrib, Diniyah & Murajaah Malam', 'description' => 'Pendalaman materi kitab dan setoran hafalan', 'sort_order' => 3, 'created_at' => now(), 'updated_at' => now()],
                ['program_id' => $smp->id, 'time_range' => '15.30 - 17.00', 'activity' => 'Bina Pribadi Islami & Pramuka/Olahraga', 'description' => 'Khusus jenjang SMP/MTs', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
                ['program_id' => $sma->id, 'time_range' => '15.30 - 17.00', 'activity' => 'Klub Bahasa & Karya Ilmiah Remaja', 'description' => 'Khusus jenjang SMA/MA', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        PsbPeriod::query()->firstOrCreate(
            ['year' => '2027/2028'],
            [
                'is_active' => true,
                'is_open' => true,
                'show_banner' => true,
                'schedule' => [
                    ['wave' => 'Gelombang 1', 'period' => 'Januari - Maret 2027', 'note' => 'Seleksi berkas & wawancara'],
                    ['wave' => 'Gelombang 2', 'period' => 'April - Juni 2027', 'note' => 'Selama kuota tersedia'],
                ],
                'requirements' => "1. Mengisi formulir konfirmasi melalui WhatsApp panitia PSB.\n2. Fotokopi Kartu Keluarga dan Akta Kelahiran.\n3. Surat keterangan sehat dan pas foto terbaru.",
                'fees' => [
                    ['item' => 'Biaya Pendaftaran', 'amount' => 'Rp 250.000'],
                    ['item' => 'Daftar Ulang & Perlengkapan', 'amount' => 'Menyesuaikan rincian brosur resmi'],
                ],
                'flow' => "1. Hubungi panitia PSB lewat tombol WhatsApp.\n2. Lengkapi berkas dan ikuti jadwal observasi/tes.\n3. Pengumuman hasil seleksi dan daftar ulang.",
            ],
        );

        if (Faq::query()->count() === 0) {
            Faq::query()->insert([
                ['question' => 'Bagaimana cara mendaftar santri baru di Kun Karima?', 'answer' => 'Calon wali santri dapat menekan tombol Daftar via WhatsApp di halaman PSB untuk langsung terhubung dengan panitia resmi.', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
                ['question' => 'Apakah tersedia program beasiswa atau keringanan biaya?', 'answer' => 'Informasi program beasiswa dan keringanan biaya dapat dikonsultasikan langsung dengan panitia PSB melalui WhatsApp resmi pondok.', 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        if (DonationProgram::query()->count() === 0) {
            DonationProgram::query()->create([
                'title' => 'Wakaf Pembangunan Asrama & Masjid Kun Karima',
                'description' => 'Salurkan infak, sedekah, dan wakaf terbaik Anda untuk mendukung fasilitas belajar dan hunian santri penghafal Al-Quran.',
                'target_type' => DonationProgram::TARGET_WHATSAPP,
                'wa_number' => '6281234567890',
                'wa_message' => 'Assalamualaikum, saya berniat menyalurkan donasi/wakaf untuk Pondok Pesantren Kun Karima.',
                'is_active' => true,
                'sort_order' => 1,
            ]);
        }

        if (Post::query()->count() === 0) {
            Post::query()->create([
                'user_id' => $superadmin->id,
                'title' => 'Pembukaan Penerimaan Santri Baru Pondok Pesantren Kun Karima',
                'slug' => 'pembukaan-penerimaan-santri-baru-kun-karima',
                'excerpt' => 'Informasi jadwal pendaftaran, persyaratan, dan kontak panitia resmi PSB Pondok Pesantren Kun Karima.',
                'body' => '<p>Pondok Pesantren Kun Karima resmi membuka pendaftaran santri baru. Calon wali santri dapat mengakses seluruh informasi jadwal, syarat, biaya, serta mengunduh brosur melalui halaman PSB atau menghubungi panitia via WhatsApp.</p>',
                'category' => 'umum',
                'is_featured' => true,
                'status' => Post::STATUS_PUBLISHED,
                'published_at' => now(),
            ]);
        }

        if (Video::query()->count() === 0) {
            Video::query()->create([
                'title' => 'Profil & Keseharian Santri Kun Karima',
                'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'sort_order' => 1,
                'is_visible' => true,
            ]);
        }
    }
}
