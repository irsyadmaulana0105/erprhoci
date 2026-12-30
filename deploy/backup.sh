#!/usr/bin/env bash
# Menyimpan database, berkas unggahan, dan .env portal dalam satu arsip. Cron menjalankannya tiap malam.
# Pakai: sudo bash deploy/backup.sh
# Salinan kedua: tulis SECOND_DIR=/mnt/backup di /etc/rochi-backup.conf. Foldernya harus di disk lain.
set -euo pipefail
umask 077

APP="$(cd "$(dirname "$0")/.." && pwd)"
CONF="${ROCHI_BACKUP_CONF:-/etc/rochi-backup.conf}"
BACKUP_DIR=/var/backups/rochi
SECOND_DIR=
KEEP=14
# shellcheck disable=SC1090
[ ! -f "$CONF" ] || . "$CONF"

DB="$(sed -n 's/^DB_DATABASE=//p' "$APP/.env" | tr -d "\"'\r")"
[ -n "$DB" ] || { echo "DB_DATABASE tidak ada di $APP/.env."; exit 1; }

prune() {
    # Nama arsip memuat tanggal, jadi urutan nama sama dengan urutan waktu.
    find "$1" -maxdepth 1 -type f -name 'rochi-*.tar.gz' | sort -r | tail -n "+$((KEEP + 1))" | while IFS= read -r old; do rm -f -- "$old"; done
}

mkdir -p "$BACKUP_DIR"
WORK="$(mktemp -d "$BACKUP_DIR/.kerja-XXXXXX")"
trap 'rm -rf -- "$WORK"' EXIT

mysqldump --single-transaction --routines --triggers --no-tablespaces --default-character-set=utf8mb4 "$DB" > "$WORK/database.sql"
tail -n 1 "$WORK/database.sql" | grep -q 'Dump completed' || { echo "Salinan database tidak lengkap."; exit 1; }
cp "$APP/.env" "$WORK/env"

NAME="rochi-$(date +%Y%m%d-%H%M%S).tar.gz"
# Unggahan bisa berubah saat dibaca. Tar memberi kode 1 untuk itu, dan arsipnya tetap utuh.
tar -czf "$WORK/$NAME" --exclude='storage/app/lang' --exclude='storage/app/backup.json' --exclude='livewire-tmp' \
    -C "$WORK" database.sql env -C "$APP" storage/app || [ $? -eq 1 ]
tar -tzf "$WORK/$NAME" > "$WORK/isi.txt"
grep -qx 'database.sql' "$WORK/isi.txt"
mv "$WORK/$NAME" "$BACKUP_DIR/$NAME"
prune "$BACKUP_DIR"
echo "Backup tersimpan: $BACKUP_DIR/$NAME"

# Folder tujuan yang disknya terlepas menjadi folder biasa di disk server, jadi nomor disknya dibandingkan.
SECOND=none
if [ -n "$SECOND_DIR" ]; then
    SECOND=failed
    if [ ! -d "$SECOND_DIR" ] || [ "$(stat -c %d "$SECOND_DIR")" = "$(stat -c %d "$BACKUP_DIR")" ]; then
        echo "Salinan kedua gagal: disk di $SECOND_DIR tidak terpasang."
    elif cp "$BACKUP_DIR/$NAME" "$SECOND_DIR/.$NAME" && cmp -s "$BACKUP_DIR/$NAME" "$SECOND_DIR/.$NAME" && mv "$SECOND_DIR/.$NAME" "$SECOND_DIR/$NAME"; then
        SECOND=ok
        prune "$SECOND_DIR"
        echo "Salinan kedua: $SECOND_DIR/$NAME"
    else
        rm -f -- "$SECOND_DIR/.$NAME" || true
        echo "Salinan kedua gagal ditulis ke $SECOND_DIR. Periksa sisa ruangnya."
    fi
fi

# Dibaca dashboard superadmin.
printf '{"at":"%s","second":"%s"}\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$SECOND" > "$WORK/backup.json"
chmod 644 "$WORK/backup.json"
mv "$WORK/backup.json" "$APP/storage/app/backup.json"
