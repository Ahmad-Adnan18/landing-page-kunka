#!/usr/bin/env bash
set -euo pipefail

# Script satu kali untuk mengarsipkan WordPress lama di kunkarima.sch.id
# (database + file) secara aman TANPA menyentuh subdomain wakaf.kunkarima.sch.id,
# lalu menyiapkan struktur folder LP-KUNKA Laravel di Hostinger hPanel.

DOMAIN_ROOT="/home/u916186251/domains/kunkarima.sch.id"
PUBLIC_HTML="$DOMAIN_ROOT/public_html"
APP_DIR="$DOMAIN_ROOT/lp-kunka"
STAMP="$(date +%Y%m%d_%H%M%S)"
ARCHIVE_DIR="$DOMAIN_ROOT/_wp_archive_${STAMP}"

echo "==> 1. Memeriksa direktori target..."
if [ ! -d "$PUBLIC_HTML" ]; then
  echo "ERROR: Direktori $PUBLIC_HTML tidak ditemukan."
  exit 1
fi

mkdir -p "$ARCHIVE_DIR" "$APP_DIR" "$DOMAIN_ROOT/_backups_lp_kunka"

echo "==> 2. Mengekspor database WordPress dari wp-config.php..."
if [ -f "$PUBLIC_HTML/wp-config.php" ]; then
  WP_CREDS="$(php -r '
    $cfg = file_get_contents($argv[1]);
    $get = function (string $key) use ($cfg): string {
        if (preg_match("/define\(\s*[\x27\"]" . preg_quote($key, "/") . "[\x27\"]\s*,\s*[\x27\"]([^\x27\"]*)[\x27\"]\s*\)/", $cfg, $m)) {
            return $m[1];
        }
        return "";
    };
    echo implode("\n", [$get("DB_HOST"), $get("DB_NAME"), $get("DB_USER"), $get("DB_PASSWORD")]);
  ' "$PUBLIC_HTML/wp-config.php")"

  WP_DB_HOST="$(printf '%s\n' "$WP_CREDS" | sed -n '1p')"
  WP_DB_NAME="$(printf '%s\n' "$WP_CREDS" | sed -n '2p')"
  WP_DB_USER="$(printf '%s\n' "$WP_CREDS" | sed -n '3p')"
  WP_DB_PASS="$(printf '%s\n' "$WP_CREDS" | sed -n '4p')"
  WP_DB_HOST="${WP_DB_HOST:-127.0.0.1}"

  if [ -n "$WP_DB_NAME" ] && [ -n "$WP_DB_USER" ]; then
    MYSQL_PWD="$WP_DB_PASS" mysqldump \
      --host="$WP_DB_HOST" \
      --user="$WP_DB_USER" \
      --single-transaction \
      --quick \
      --no-tablespaces \
      "$WP_DB_NAME" | gzip > "$ARCHIVE_DIR/wp-db-${WP_DB_NAME}.sql.gz"
    echo "    Database WordPress ($WP_DB_NAME) tersimpan ke: $ARCHIVE_DIR/wp-db-${WP_DB_NAME}.sql.gz"
  else
    echo "    PERINGATAN: Kredensial DB di wp-config.php tidak terbaca, lewati dump otomatis."
  fi
else
  echo "    wp-config.php tidak ditemukan, melewati dump WordPress."
fi

echo "==> 3. Mengarsipkan file & folder WordPress (mempertahankan public_html/wakaf)..."
WP_ENTRIES=()
for entry in \
  wp-admin wp-content wp-includes \
  wp-activate.php wp-blog-header.php wp-comments-post.php wp-config.php \
  wp-config-sample.php wp-cron.php wp-links-opml.php wp-load.php \
  wp-login.php wp-mail.php wp-settings.php wp-signup.php wp-trackback.php \
  xmlrpc.php index.php .htaccess .htaccess.bk license.txt readme.html robots.txt \
  shop images 143078 .private
do
  if [ -e "$PUBLIC_HTML/$entry" ] || [ -L "$PUBLIC_HTML/$entry" ]; then
    WP_ENTRIES+=("$entry")
  fi
done

if [ "${#WP_ENTRIES[@]}" -gt 0 ]; then
  tar -czf "$ARCHIVE_DIR/wp-files.tar.gz" -C "$PUBLIC_HTML" "${WP_ENTRIES[@]}"
  if [ ! -s "$ARCHIVE_DIR/wp-files.tar.gz" ]; then
    echo "ERROR: Arsip wp-files.tar.gz gagal dibuat atau kosong. Tidak ada file yang dihapus."
    exit 1
  fi
  echo "    Arsip file tersimpan ke: $ARCHIVE_DIR/wp-files.tar.gz"

  for entry in "${WP_ENTRIES[@]}"; do
    if [ "$entry" != "wakaf" ]; then
      rm -rf "${PUBLIC_HTML:?}/${entry:?}"
    fi
  done
  echo "    File WordPress lama di public_html sudah dibersihkan (folder wakaf tetap utuh)."
else
  echo "    Tidak ada file WordPress lama tersisa di public_html."
fi

echo "==> 4. Menyiapkan struktur direktori Laravel di $APP_DIR..."
mkdir -p \
  "$APP_DIR/storage/app/public" \
  "$APP_DIR/storage/framework/cache/data" \
  "$APP_DIR/storage/framework/sessions" \
  "$APP_DIR/storage/framework/views" \
  "$APP_DIR/storage/logs" \
  "$APP_DIR/bootstrap/cache"

if [ ! -f "$APP_DIR/.env" ] && [ -f "$APP_DIR/.env.example" ]; then
  cp "$APP_DIR/.env.example" "$APP_DIR/.env"
  echo "    .env awal disalin dari .env.example (silakan sesuaikan isi produksi)."
fi

echo "==> 5. Menyiapkan front controller & .htaccess di public_html..."
cat > "$PUBLIC_HTML/index.php" <<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appBase = dirname(__DIR__).'/lp-kunka';

if (file_exists($maintenance = $appBase.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appBase.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appBase.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
PHP

cat > "$PUBLIC_HTML/.htaccess" <<'HTACCESS'
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Jangan izinkan akses langsung ke subdirektori wakaf melalui domain utama
    RewriteRule ^wakaf(/.*)?$ - [R=404,L]

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Handle X-XSRF-Token Header
    RewriteCond %{HTTP:x-xsrf-token} .
    RewriteRule .* - [E=HTTP_X_XSRF_TOKEN:%{HTTP:X-XSRF-Token}]

    # Redirect Trailing Slashes If Not A Folder...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    # Send Requests To Front Controller...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
HTACCESS

ln -sfn ../lp-kunka/public/build "$PUBLIC_HTML/build"
ln -sfn ../lp-kunka/public/images "$PUBLIC_HTML/images"
ln -sfn ../lp-kunka/storage/app/public "$PUBLIC_HTML/storage"
ln -sfn ../lp-kunka/public/favicon.ico "$PUBLIC_HTML/favicon.ico"
ln -sfn ../lp-kunka/public/robots.txt "$PUBLIC_HTML/robots.txt"

echo ""
echo "SELESAI! Ringkasan:"
echo "  - Arsip WordPress : $ARCHIVE_DIR"
echo "  - Folder wakaf    : $( [ -d "$PUBLIC_HTML/wakaf" ] && echo 'AMAN (masih ada)' || echo 'TIDAK DITEMUKAN' )"
echo "  - Folder Laravel  : $APP_DIR"
echo "  - Public Root     : $PUBLIC_HTML"
