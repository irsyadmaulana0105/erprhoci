#!/usr/bin/env bash
# Mengembalikan portal ke isi sebuah arsip backup. Isi yang sekarang disimpan dulu.
# Pakai: sudo bash deploy/pulihkan.sh /var/backups/rochi/rochi-20260101-011500.tar.gz
set -euo pipefail
umask 077

[ "$(id -u)" -eq 0 ] || { echo "Jalankan dengan sudo."; exit 1; }
APP="$(cd "$(dirname "$0")/.." && pwd)"
ARCHIVE="${1:-}"
[ -f "$ARCHIVE" ] || { echo "Sebutkan arsipnya. Yang tersedia:"; ls -1 /var/backups/rochi/rochi-*.tar.gz 2>/dev/null || echo "  (belum ada)"; exit 1; }
ARCHIVE="$(realpath "$ARCHIVE")"

DB="$(sed -n 's/^DB_DATABASE=//p' "$APP/.env" | tr -d "\"'\r")"
[[ "$DB" =~ ^[A-Za-z0-9_]+$ ]] || { echo "DB_DATABASE di $APP/.env tidak bisa dipakai."; exit 1; }

WORK="$(mktemp -d "$APP/storage/.pulih-XXXXXX")"
trap 'rm -rf -- "$WORK"' EXIT
tar -xzf "$ARCHIVE" -C "$WORK"
tail -n 1 "$WORK/database.sql" | grep -q 'Dump completed' || { echo "Database di arsip ini tidak lengkap. Belum ada yang diubah."; exit 1; }
[ -d "$WORK/storage/app" ] || { echo "Berkas unggahan tidak ada di arsip ini. Belum ada yang diubah."; exit 1; }

echo "Semua data portal akan diganti dengan isi $(basename "$ARCHIVE")."
read -r -p "Ketik PULIHKAN untuk melanjutkan: " ANSWER
[ "$ANSWER" = PULIHKAN ] || { echo "Dibatalkan. Belum ada yang diubah."; exit 1; }

cd "$APP"
artisan() { runuser -u www-data -- php artisan "$@"; }

artisan down
trap 'rm -rf -- "$WORK"; echo "Pemulihan berhenti di tengah. Portal masih ditutup. Isi sebelumnya ada di arsip terbaru /var/backups/rochi."' EXIT
echo "Menyimpan isi yang sekarang"
bash deploy/backup.sh

mysql -e "DROP DATABASE \`$DB\`; CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql --default-character-set=utf8mb4 "$DB" < "$WORK/database.sql"

OLD="storage/app.sebelum-$(date +%Y%m%d-%H%M%S)"
mv storage/app "$OLD"
mv "$WORK/storage/app" storage/app
[ ! -f "$OLD/backup.json" ] || cp "$OLD/backup.json" storage/app/backup.json
mkdir -p storage/app/public storage/app/lang
cp resources/data/lang/*.json storage/app/lang/

# Kata sandi email di database terkunci dengan APP_KEY dari arsip.
KEY="$(sed -n 's/^APP_KEY=//p' "$WORK/env")"
[ -z "$KEY" ] || sed -i "s|^APP_KEY=.*|APP_KEY=$KEY|" .env

chown -R www-data:www-data storage
artisan migrate --force
artisan optimize:clear
artisan up
trap 'rm -rf -- "$WORK"' EXIT
echo "Portal sudah kembali ke isi $(basename "$ARCHIVE"). Berkas unggahan sebelumnya ada di $APP/$OLD."
