# Panduan CI/CD GitHub -> Hostinger hPanel (`kunkarima.sch.id`)

Panduan ini disusun khusus untuk akun Hostinger `u916186251` dengan menjaga agar:
1. Subdomain aktif **`wakaf.kunkarima.sch.id`** di `public_html/wakaf/` tetap berjalan normal tanpa tersentuh.
2. File WordPress lama & database **`u916186251_30hz5`** terarsip rapi di luar `public_html`.
3. Kode aplikasi LP-KUNKA (`lp-kunka/`) dan `.env` berada di luar `public_html`.

---

## 1. Status Resource Hostinger Saat Ini
- **Akun SSH / Hosting Username:** `u916186251`
- **Database WordPress Lama (tetap disimpan):** `u916186251_30hz5` (user `u916186251_gVqgC`)
- **Database Baru LP-KUNKA (sudah dibuat):**
  - `DB_DATABASE=u916186251_lp_kunka`
  - `DB_USERNAME=u916186251_lpkunka`
  - `DB_HOST=127.0.0.1` (`port 3306`)
  - *Password awal dibuat acak. Atur/ganti kapan saja dari menu **hPanel -> Databases -> Management** (`u916186251_lp_kunka`).*

---

## 2. Isi Secrets di GitHub Repository
Buka repository `https://github.com/Ahmad-Adnan18/landing-page-kunka` -> **Settings -> Secrets and variables -> Actions -> New repository secret**, lalu tambahkan 4 secret berikut dari menu **hPanel -> Advanced -> SSH Access**:

| Nama Secret | Contoh Isi |
| :--- | :--- |
| `HOSTINGER_SSH_HOST` | IP / hostname SSH Hostinger (`srv1151.hstgr.io` atau IP di halaman SSH Access hPanel) |
| `HOSTINGER_SSH_PORT` | `65002` |
| `HOSTINGER_SSH_USER` | `u916186251` |
| `HOSTINGER_SSH_KEY` | Isi private key SSH (`~/.ssh/id_ed25519` atau kunci baru khusus deploy yang public key-nya ditambahkan di hPanel SSH Access) |

---

## 3. Urutan Cutover Pertama Kali (Sekali Saja)

### A. Push kode ke GitHub (`main`)
Workflow `.github/workflows/deploy.yml` otomatis mengetes proyek lalu mengirim hasil build (`vendor/` + `public/build/`) ke `/home/u916186251/domains/kunkarima.sch.id/lp-kunka/`. Selama `wp-config.php` masih ada di `public_html/`, deploy **tidak akan** mengganggu website WordPress yang sedang tayang.

### B. Arsipkan WordPress & Aktifkan LP-KUNKA lewat SSH
Login ke SSH Hostinger (port `65002`), lalu jalankan skrip arsip dari repo:
```bash
bash <(curl -fsSL https://raw.githubusercontent.com/Ahmad-Adnan18/landing-page-kunka/main/deploy/hpanel-archive-wp-and-prepare.sh)
```
*(Jika repo GitHub bersifat **Private**, salin isi file `deploy/hpanel-archive-wp-and-prepare.sh` dan jalankan langsung lewat terminal SSH).*

Skrip tersebut akan otomatis:
1. Mengekspor database WordPress `u916186251_30hz5` ke `/home/u916186251/domains/kunkarima.sch.id/_wp_archive_YYYYMMDD_HHMMSS/wp-db-*.sql.gz`.
2. Mengarsipkan seluruh file/folder WordPress lama ke `wp-files.tar.gz` lalu membersihkannya dari `public_html/` **tanpa menghapus `public_html/wakaf/`**.
3. Menyiapkan `public_html/index.php`, `public_html/.htaccess`, dan symlink aset ke `../lp-kunka/`.

### C. Buat `.env` Produksi & Jalankan Migrasi Awal
Di terminal SSH Hostinger:
```bash
cd /home/u916186251/domains/kunkarima.sch.id/lp-kunka
nano .env   # Isi sesuai deploy/.env.hpanel.example + password DB u916186251_lp_kunka
```
Lalu jalankan dengan PHP 8.4:
```bash
/opt/alt/php84/usr/bin/php artisan key:generate --force
/opt/alt/php84/usr/bin/php artisan migrate --force
/opt/alt/php84/usr/bin/php artisan db:seed --class=KunKarimaSeeder --force
/opt/alt/php84/usr/bin/php artisan optimize
```

### D. Naikkan Versi PHP `kunkarima.sch.id` ke PHP 8.4
Pastikan versi PHP domain `kunkarima.sch.id` diubah dari `8.3` ke **`8.4`** di **hPanel -> Advanced -> PHP Configuration** (atau minta asisten mengubahnya lewat Hostinger Connector setelah langkah arsip selesai).

### E. Login Admin & Ganti Password Bawaan
Buka `https://kunkarima.sch.id/login`, masuk dengan akun awal dari seeder (`superadmin@kunkarima.id`), lalu segera ubah kata sandinya.

---

## 4. Deploy Harian Setelah Aktif
Cukup `git push origin main` dari laptop. GitHub Actions otomatis:
1. Menjalankan seluruh tes PHPUnit.
2. Membangun asset production Vite & Composer `--no-dev`.
3. Menyinkronkan pembaruan ke `/home/u916186251/domains/kunkarima.sch.id/lp-kunka/` tanpa menghapus `.env`, folder `storage/` upload media, ataupun `public_html/wakaf/`.
4. Menjalankan `php artisan migrate --force` dan `php artisan optimize`.
