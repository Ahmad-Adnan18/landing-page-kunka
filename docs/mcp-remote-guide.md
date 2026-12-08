# Panduan Koneksi Remote MCP Server (Claude & ChatGPT Web / HP)

Endpoint Remote MCP resmi untuk pengelolaan konten website **Pondok Pesantren Kun Karima**:

- **URL Server MCP:** `https://kunkarima.sch.id/mcp/kunka`
- **Protokol:** Streamable HTTP (stateless JSON-RPC 2.0) + OAuth 2.1 + PKCE (`S256`)

## Cara Menghubungkan (Untuk Pengurus / Klien)

### 1. Claude (Web, Desktop, atau Aplikasi HP)
1. Buka akun Claude berbayar (Pro / Max / Team / Enterprise) > **Settings** > **Connectors** > **Add custom connector**.
2. Isi Nama: `Kun Karima CMS`, lalu tempel URL: `https://kunkarima.sch.id/mcp/kunka`.
3. Klik **Connect** / **Authorize**.
4. Anda akan diarahkan ke halaman login web Kun Karima: masuk memakai email dan password akun pengurus (Superadmin atau Editor), lalu klik **Izinkan Akses**.

### 2. ChatGPT (Web atau Aplikasi HP)
1. Pastikan paket ChatGPT mendukung Custom MCP Connectors (Plus / Pro / Team / Enterprise) dan aktifkan **Developer Mode** di **Settings** > **Connectors**.
2. Pilih **Create / Add MCP Connector**, masukkan URL `https://kunkarima.sch.id/mcp/kunka` dengan tipe autentikasi **OAuth**.
3. Login dengan akun pengurus Kun Karima lalu klik **Izinkan Akses**.

## Mitigasi Keamanan & Alur Konfirmasi 2-Tahap

1. **RBAC Per Akun:** Daftar tool yang terlihat di Claude/ChatGPT otomatis disaring sesuai hak akses akun (`manage_posts`, `manage_videos`, `manage_programs`, `manage_psb`, `manage_pages`). Akun nonaktif atau user biasa ditolak (HTTP 403).
2. **Alur `propose` dan `confirm`:** Semua aksi ubah/tambah konten melalui `propose_*` **tidak langsung mengubah database**, melainkan membuat draf pratinjau berumur 15 menit (`proposal_id` unik per user). Perubahan baru ditulis ke database secara atomik setelah memanggil `confirm_proposal(proposal_id)` dan dicatat di **Log Aktivitas** (`mcp_ai`).
3. **Domain Redirect OAuth Dibatasi:** `config/mcp.php` membatasi Dynamic Client Registration hanya ke domain tepercaya (`claude.ai`, `claude.com`, `chatgpt.com`, `chat.openai.com`, `platform.openai.com`, `localhost`, `127.0.0.1`) dan skema aplikasi `claude://` serta `chatgpt://`.
4. **Batasan Ketat:** Penghapusan data, publikasi langsung berita baru (selalu `draft`), pengelolaan User/Role, dan perubahan target/WhatsApp donasi tidak diekspos lewat MCP.
5. **Kunci OAuth di Server:** Pipeline `.github/workflows/deploy.yml` otomatis membuat `storage/oauth-private.key` dan `storage/oauth-public.key` sekali jika belum ada dengan permission `chmod 600`.
