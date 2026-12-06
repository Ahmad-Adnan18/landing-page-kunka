# Panduan Deploy & Operasional VPS (Kun Karima)

## 1. Prasyarat Server
- PHP 8.4+ dengan ekstensi `pdo_mysql`, `gd` (dukungan WebP), `zip`, `mbstring`, `openssl`, `intl`, `fileinfo`, `xml`
- Node.js 22+ & npm
- MySQL 8+ / MariaDB 10.6+
- Nginx + SSL (Let's Encrypt HTTPS)
- Supervisor

## 2. Konfigurasi `.env` Produksi (MySQL)
```env
APP_NAME="Kun Karima"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://kunkarima.id
APP_LOCALE=id
APP_FALLBACK_LOCALE=id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kunkarima_prod
DB_USERNAME=kunkarima_user
DB_PASSWORD=GANTI_PASSWORD_KUAT

INERTIA_SSR_ENABLED=true
BACKUP_PATH=/var/backups/kunkarima
BACKUP_RETENTION_DAYS=14
```

## 3. Build & Migrasi Awal
```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --class=KunKarimaSeeder --force
php artisan storage:link
npm ci
npm run build:ssr
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

> **Penting:** Segera login sebagai `superadmin@kunkarima.id` di `/login`, lalu ganti kata sandi bawaan (`password`) melalui menu **Pengguna** atau **Pengaturan Profil**.

## 4. Menjaga SSR & Queue Tetap Hidup (Supervisor)
1. Salin `deploy/supervisor-ssr.conf.example` ke `/etc/supervisor/conf.d/kunkarima.conf` dan sesuaikan path proyek.
2. Jalankan:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start kunkarima-ssr:* kunkarima-worker:*
php artisan inertia:check-ssr
```

## 5. Jadwal Backup Harian & Pemantauan SSR (Cron)
Tambahkan baris berikut ke `crontab -e` untuk user `www-data`:
```cron
* * * * * cd /var/www/lp-kunka && php artisan schedule:run >> /dev/null 2>&1
```
Jadwal di `routes/console.php` otomatis menjalankan `php artisan site:backup` setiap hari pukul `02:30`, menyimpan arsip ke `BACKUP_PATH` (lokasi terpisah dari web root) dan menghapus arsip yang lebih lama dari `BACKUP_RETENTION_DAYS` (14 hari).

Untuk memulihkan cadangan jika diperlukan:
```bash
php artisan site:restore /var/backups/kunkarima/kunkarima-backup-YYYY-MM-DD_HHMMSS.zip
```
