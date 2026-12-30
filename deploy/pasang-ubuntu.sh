#!/usr/bin/env bash
# Memasang atau memperbarui portal RHOCI di Ubuntu Server. Aman dijalankan ulang.
# Pakai: sudo bash deploy/pasang-ubuntu.sh [alamat]   contoh alamat: 192.168.1.10
set -euo pipefail

[ "$(id -u)" -eq 0 ] || { echo "Jalankan dengan sudo."; exit 1; }

APP="$(cd "$(dirname "$0")/.." && pwd)"
ADDRESS="${1:-$(hostname -I | awk '{print $1}')}"
export DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1
cd "$APP"

case "$APP" in /home/*|/root/*) echo "Pindahkan folder ini ke /var/www/rochi dulu. Web server tidak bisa membaca folder home."; exit 1 ;; esac

step() { printf '\n== %s\n' "$1"; }
artisan() { runuser -u www-data -- php artisan "$@"; }
env_set() {
    if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi
}

step "Memasang paket"
apt-get update -q
apt-get install -y -q nginx mysql-server php-fpm php-cli php-mysql php-sqlite3 php-bcmath php-curl php-gd php-intl php-mbstring php-xml php-zip \
    composer nodejs npm tesseract-ocr tesseract-ocr-ind git unzip cron
PHP_VERSION="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
php -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);' || { echo "PHP $PHP_VERSION terlalu lama. Pakai Ubuntu 26.04 atau yang lebih baru."; exit 1; }
systemctl enable --now mysql "php$PHP_VERSION-fpm" nginx cron

step "Menyiapkan database"
if [ ! -f .env ]; then
    DB_PASS="$(openssl rand -hex 16)"
    mysql <<SQL
CREATE DATABASE IF NOT EXISTS rochi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'rochi'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER 'rochi'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON rochi.* TO 'rochi'@'localhost';
SQL
    install -m 640 -o root -g www-data .env.example .env
    env_set DB_HOST localhost
    env_set DB_USERNAME rochi
    env_set DB_PASSWORD "$DB_PASS"
    env_set APP_ENV production
    env_set APP_DEBUG false
fi
env_set APP_URL "https://$ADDRESS"
# Aplikasi menulis teks baru ke file bahasa, jadi salinannya disimpan di storage dan file git tidak berubah.
env_set TRANSMATIC_FILE_PATH storage/app/lang
chown root:www-data .env
chmod 640 .env

HAS_DATA="$(mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$(sed -n 's/^DB_DATABASE=//p' .env | tr -d "\"'")' AND table_name = 'migrations'")"
if [ "$HAS_DATA" = 1 ]; then
    step "Menyimpan backup sebelum memperbarui"
    bash deploy/backup.sh
fi

step "Memasang aplikasi"
mkdir -p storage/app/public storage/framework/{cache/data,sessions,views} storage/logs storage/app/lang bootstrap/cache
cp resources/data/lang/*.json storage/app/lang/
rm -f bootstrap/cache/*.php
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
npm ci --no-audit --no-fund
npm run build
grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force
[ -L public/storage ] || php artisan storage:link
chown -R www-data:www-data storage bootstrap/cache
artisan migrate --force
artisan optimize:clear

step "Mengatur web server"
cat > "/etc/php/$PHP_VERSION/fpm/conf.d/99-rochi.ini" <<'INI'
upload_max_filesize = 16M
post_max_size = 20M
max_execution_time = 120
memory_limit = 512M
INI
# Absensi membaca lokasi, dan browser hanya mengizinkannya lewat https.
CERT=/etc/ssl/rochi
if ! openssl x509 -in "$CERT/portal.crt" -noout -checkend 2592000 -ext subjectAltName 2>/dev/null | grep -qwF -- "$ADDRESS"; then
    NAMES=""
    for name in $(printf '%s\n' "$ADDRESS" $(hostname -I) "$(hostname).local" | sort -u); do
        case "$name" in *:*) continue ;; *[!0-9.]*) kind=DNS ;; *) kind=IP ;; esac
        NAMES="$NAMES,$kind:$name"
    done
    install -d -m 700 "$CERT"
    openssl req -x509 -newkey rsa:2048 -nodes -days 820 -subj "/CN=Portal" -addext "subjectAltName=${NAMES#,}" \
        -addext "extendedKeyUsage=serverAuth" -keyout "$CERT/portal.key" -out "$CERT/portal.crt" 2>/dev/null
    chmod 600 "$CERT/portal.key"
fi
cat > /etc/nginx/sites-available/rochi <<NGINX
server {
    listen 80 default_server;
    server_name _;
    return 307 https://\$host\$request_uri;
}

server {
    listen 443 ssl default_server;
    ssl_certificate $CERT/portal.crt;
    ssl_certificate_key $CERT/portal.key;
    server_name $ADDRESS _;
    root $APP/public;
    index index.php;
    client_max_body_size 20M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ ^/index\.php(/|\$) {
        fastcgi_pass unix:/run/php/php$PHP_VERSION-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 120;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
NGINX
ln -sf /etc/nginx/sites-available/rochi /etc/nginx/sites-enabled/rochi
[ ! -L /etc/nginx/sites-enabled/default ] || rm /etc/nginx/sites-enabled/default
nginx -t
systemctl restart "php$PHP_VERSION-fpm"
systemctl reload nginx

step "Menyalakan pengingat dan backup otomatis"
cat > /etc/cron.d/rochi <<CRON
* * * * * www-data cd $APP && php artisan schedule:run >> /dev/null 2>&1
15 1 * * * root bash $APP/deploy/backup.sh >> /var/log/rochi-backup.log 2>&1
CRON
[ -f storage/app/backup.json ] || bash deploy/backup.sh

if [ ! -f /etc/rochi-backup.conf ]; then
    printf '%s\n' '# Folder di disk lain untuk salinan kedua, misalnya /mnt/backup' 'SECOND_DIR=' > /etc/rochi-backup.conf
    chmod 600 /etc/rochi-backup.conf
fi

step "Memeriksa"
READY=
for _ in 1 2 3 4 5 6 7 8 9 10; do
    if curl -fsk -o /dev/null "https://127.0.0.1/company/login"; then READY=1; break; fi
    sleep 1
done
[ -n "$READY" ] || { echo "Halaman login belum terbuka. Lihat $APP/storage/logs/laravel.log dan /var/log/nginx/error.log."; exit 1; }
[ "$(curl -s -o /dev/null -w '%{redirect_url}' "http://127.0.0.1/company/login")" = "https://127.0.0.1/company/login" ] || { echo "Alamat http belum pindah ke https. Lihat /var/log/nginx/error.log."; exit 1; }
echo "Halaman login terbuka. Alamat http otomatis pindah ke https."
echo
echo "Portal: https://$ADDRESS/portal"
echo "Absen: https://$ADDRESS/absensi"
echo "Browser memberi peringatan sertifikat saat pertama dibuka. Pilih Lanjutan, lalu Lanjutkan."
echo "Kalau ini pemasangan pertama, buat akun admin lalu isi profil dan katalog:"
echo "  sudo -u www-data php artisan rochi:install"
echo "  sudo -u www-data php artisan rochi:content"
