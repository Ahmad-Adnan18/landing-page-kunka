# Rencana Pengembangan Asisten Konten AI (BYOK OpenAI-Compatible)

Dokumen ini merangkum rencana arsitektur, keamanan, dan tahapan implementasi **Asisten Konten AI** di panel `/admin` Pondok Pesantren Kun Karima, dengan dukungan **BYOK (Bring Your Own Key)** untuk provider berbasis protokol **OpenAI-Compatible API**.

---

## 1. Tujuan & Prinsip Desain

- **Target pengguna utama:** Pengurus pondok non-teknis (Editor & Superadmin) langsung dari browser tanpa perlu langganan Claude Pro / ChatGPT Business dan tanpa setup MCP client eksternal.
- **Model pembiayaan:** Pengurus/pondok memasang **API Key & model pilihan sendiri** (Gemini API, OpenAI, Groq, OpenRouter, DeepSeek, atau endpoint OpenAI-compatible lainnya) langsung di menu **Pengaturan Situs** (`/admin/pengaturan`).
- **Arsitektur siap berkembang:** Logika bisnis admin diekstrak ke **Service Layer** lebih dulu. Untuk versi awal dipakai oleh Asisten AI internal `/admin`, dan sewaktu-waktu tetap bisa dibungkus menjadi `laravel/mcp` untuk kebutuhan agensi/developer tanpa menulis ulang logika bisnis.
- **Prinsip keamanan:**
  - *Preview-before-Commit:* Aksi ubah/tambah data tidak langsung menimpa database tanpa konfirmasi. AI menampilkan kartu pratinjau (*Sebelum vs Sesudah*), lalu admin menekan **Terapkan Perubahan** atau **Batal**.
  - *Draft-first untuk Berita:* AI hanya membuat atau mengedit artikel pada status `draft`; publikasi (`published`) tetap dilakukan admin setelah review visual & foto sampul.
  - *RBAC konsisten:* AI mewarisi role & permission `spatie/permission` milik user yang sedang login.

---

## 2. Pengaturan Provider OpenAI-Compatible (BYOK)

Di halaman `/admin/pengaturan` (khusus **Superadmin**), ditambahkan kartu **Asisten Konten AI**:

| Field | Keterangan UX (Ramah Awam) | Penyimpanan & Validasi |
| :--- | :--- | :--- |
| Aktifkan Asisten AI | Toggle ON/OFF (jika OFF, menu Asisten disembunyikan) | Boolean di config/setting |
| Preset Provider | Pilihan cepat: *Google Gemini*, *OpenAI*, *Groq*, *OpenRouter*, *Custom Endpoint* | Otomatis mengisi `Base URL` & saran nama model |
| Base URL API | Terisi otomatis dari preset, bisa diedit pada mode Custom | Wajib `https://`, tolak IP lokal/private (anti-SSRF) |
| API Key | Input password; saat tersimpan hanya tampil status masked (`••••12ab`) | **Wajib terenkripsi** (`Crypt::encryptString`) di tabel terpisah tanpa mencatat raw key ke `activity_log` |
| Model | Contoh: `gemini-2.5-flash`, `gpt-4o-mini`, `llama-3.3-70b-versatile` | String tervalidasi (`max:120`) |
| Tombol Tes Koneksi | Uji 1 request singkat + cek dukungan *tool calling* sebelum disimpan/dipakai | Mengembalikan status sukses atau pesan error yang jelas |

### Keamanan Khusus BYOK
1. **Jangan gunakan `Setting::setValue('ai_api_key', ...)` secara mentah**, karena model [Setting.php](file:///d:/PERSONAL/LARAVEL_HERD/LP-KUNKA/app/Models/Setting.php) mencatat `key` & `value` ke `activity_log` dan mem-broadcast cache `allKeyed()`. Simpan kredensial AI di tabel/model tersendiri (misal `ai_settings`) dengan `$hidden = ['api_key_encrypted']` dan audit log hanya mencatat event *"Konfigurasi AI diperbarui"*, tanpa isi key.
2. **Jangan kirim API key asli ke Inertia/Vue props.** Frontend hanya menerima `has_api_key: bool` dan `api_key_last4`.
3. **Anti-SSRF pada `base_url`:** Validasi skema `https://` dan pastikan host tidak me-resolve ke IP privat/loopback (`127.0.0.1`, `10.x`, `192.168.x`, `169.254.x`).
4. **Rate limit & batas token:** Batasi misal `30` permintaan chat/jam per user dan `max_tokens` wajar agar tagihan API pengguna tidak melonjak jika terjadi loop/spam.

---

## 3. Peta Aksi & Batasan Hak Akses AI

### A. Aksi Baca (Read Tools - Otomatis tanpa konfirmasi)
- `get_page(hero | portal | profil)`
- `list_posts(status, category, search)`
- `list_videos`
- `list_programs` & `list_schedules`
- `list_psb_periods` & `list_faqs`
- `list_media` (daftar gambar yang sudah diunggah di `/admin`, agar AI memilih path yang valid tanpa halusinasi URL)

### B. Aksi Tulis dengan Kartu Konfirmasi (Write Tools - Wajib klik "Terapkan")
- `create_post_draft` / `update_post_draft`: Merapikan catatan WhatsApp / draf artikel menjadi berita rapi berstatus `draft` (`HtmlSanitizerService`, unique slug, honor batas 3 berita unggulan).
- `upsert_video`: Tambah atau ubah tautan YouTube (`ValidationRules::youtubeUrl`).
- `upsert_schedule`: Tambah atau ubah jadwal harian umum / per jenjang.
- `upsert_faq`: Tambah atau ubah FAQ PSB.
- `update_portal_slides`: Tambah, susun ulang, atau ubah teks/tema kartu Slider Layanan Utama.
- `update_hero_text`: Ubah judul utama / highlight Hero (teks `arabic_title` tidak diubah kecuali diminta eksplisit oleh user).
- `update_psb_period`: Khusus Superadmin atau Editor berizin `manage_psb`, wajib menampilkan pratinjau nominal biaya & syarat secara mencolok sebelum diterapkan.

### C. Aksi yang Dilarang untuk AI (Blacklist Permanen)
- CRUD User, Role, dan Permission (`/admin/pengguna`).
- Perubahan `target_url`, `wa_number`, dan `wa_message` pada program Donasi (`/admin/donasi`).
- Pengaturan sensitif (`/admin/pengaturan` seperti `wa_psb_number`, `ga4_measurement_id`, `umami_*`, serta kredensial API AI itu sendiri).
- Hapus permanen Program Donasi, Periode PSB, atau Berita berstatus `published`.

---

## 4. Rencana Tahapan Pengerjaan

### Fase 1: Refactor Service Layer & Lengkapi Audit Trail (1-2 Hari)
*Memberi nilai langsung bagi kualitas kode meskipun fitur AI belum diaktifkan.*
1. Pindahkan duplikasi `toRelativeStoragePath()` dari 4 controller (`DonationProgramController`, `PageController`, `PostController`, `PsbController`) ke satu method di [ImageService.php](file:///d:/PERSONAL/LARAVEL_HERD/LP-KUNKA/app/Services/ImageService.php).
2. Ekstrak logika tulis dari controller ke Service Layer (`app/Services/Cms/`):
   - `PageContentService` (Hero, Portal Slides, Profil + cleanup gambar yatim)
   - `PostService` (unique slug, sanitasi HTML, batas 3 berita unggulan, draft-only delete check)
   - `ProgramScheduleService`
   - `PsbService` (transaksi periode aktif tunggal, FAQ)
   - `VideoService`
   - `MediaLibraryService` (daftar media di `storage/app/public`)
3. Lengkapi `LogsActivity` pada model [Page.php](file:///d:/PERSONAL/LARAVEL_HERD/LP-KUNKA/app/Models/Page.php) (`content`), [Post.php](file:///d:/PERSONAL/LARAVEL_HERD/LP-KUNKA/app/Models/Post.php) (`excerpt`, `body`), [Program.php](file:///d:/PERSONAL/LARAVEL_HERD/LP-KUNKA/app/Models/Program.php) (`description`, `daily_activities`), dan [PsbPeriod.php](file:///d:/PERSONAL/LARAVEL_HERD/LP-KUNKA/app/Models/PsbPeriod.php) (`content`).

### Fase 2: Integrasi BYOK Provider & Klien OpenAI-Compatible (1-2 Hari)
1. Buat migrasi tabel `ai_settings` (atau model terenkripsi terpisah dari `settings`) + validasi anti-SSRF pada `base_url`.
2. Buat `OpenAiCompatibleClient` di Laravel menggunakan `Illuminate\Support\Facades\Http` (timeout aman untuk shared hosting hPanel ~25 detik, tanpa SSE panjang, mendukung `tools` & `tool_calls`).
3. Tambahkan form pengaturan BYOK + tombol **Tes Koneksi AI** di [SettingController.php](file:///d:/PERSONAL/LARAVEL_HERD/LP-KUNKA/app/Http/Controllers/Admin/SettingController.php) dan [Settings.vue](file:///d:/PERSONAL/LARAVEL_HERD/LP-KUNKA/resources/js/pages/admin/Settings.vue).

### Fase 3: Engine Tool-Calling & Kartu Pratinjau (2 Hari)
1. Buat `AssistantOrchestrator` yang memfilter tool berdasarkan permission user login.
2. Pisahkan antara **eksekusi baca** (langsung dijalankan untuk memberi konteks ke AI) dan **usulan tulis** (disimpan sementara sebagai `pending_action` di session/cache selama 15 menit dan dikembalikan sebagai pratinjau *Sebelum vs Sesudah*).
3. Buat endpoint `POST /admin/asisten/chat` dan `POST /admin/asisten/apply` (plus tabel/log `ai_action_logs` untuk audit siapa memerintahkan apa).

### Fase 4: UI "Asisten Konten" di Panel Admin (1-2 Hari)
1. Tambahkan menu **Asisten Konten** di sidebar `AppLayout.vue` (hanya muncul jika Superadmin mengaktifkan fitur AI dan user punya minimal 1 permission konten).
2. Sertakan tombol *Prompt Cepat*, tombol lampirkan foto (`/admin/media/upload`), kartu pratinjau perubahan dengan tombol **Terapkan Perubahan** / **Batal**, dan tautan langsung ke halaman hasil edit (`/admin/berita/...`, `/admin/halaman`, dll.).
3. Tambah feature test lengkap dengan `Http::fake()` untuk menguji tool-calling, proteksi RBAC Editor vs Superadmin, anti-SSRF `base_url`, dan masking API key.

---

## 5. Catatan Produksi (Hostinger hPanel)
- Endpoint AI berjalan via `Http::post()` sinkron dengan batas waktu pendek (`timeout(25)`) agar cocok dengan batas PHP-FPM shared hosting hPanel.
- File media tetap diunggah lewat panel admin (upload standar WebP) atau tombol lampiran di chat; AI tidak menerima file binary/base64 raksasa di prompt.
- Jika suatu saat dibutuhkan akses MCP eksternal (`laravel/mcp`), seluruh `app/Services/Cms/*` dari Fase 1 dapat langsung dipakai ulang.
