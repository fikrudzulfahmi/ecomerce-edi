#!/bin/bash
# Deploy ecomerce-edi di shared hosting. Dipanggil webhook-deploy.php.
# Manual: bash ~/APP/.hosting/deploy.sh
#
# Path diturunkan dari lokasi script, BUKAN $HOME: proses web LiteSpeed/FPM
# sering jalan tanpa HOME sehingga "$HOME/APP" jadi "/APP".

set -o pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")" && pwd)"
APP_PATH="$(dirname "$SCRIPT_DIR")"
STATE_DIR="$SCRIPT_DIR/state"
LOG_FILE="$STATE_DIR/deploy.log"
BRANCH="main"
BACKEND="$APP_PATH/backend"

mkdir -p "$STATE_DIR" 2>/dev/null

# git/composer butuh HOME yang benar (agar credential helper ketemu).
_uid_home="$(getent passwd "$(id -un)" 2>/dev/null | cut -d: -f6)"
[ -d "$_uid_home" ] && export HOME="$_uid_home"
export GIT_TERMINAL_PROMPT=0

log()  { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $1" >> "$LOG_FILE"; }
fail() { log "ERROR: $1"; log "========== DEPLOY GAGAL =========="; exit 1; }

PHP_BIN="$(command -v php 2>/dev/null || true)"
if [ -z "$PHP_BIN" ]; then
    for c in /usr/local/bin/php /usr/bin/php \
             /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php \
             /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php; do
        [ -x "$c" ] && { PHP_BIN="$c"; break; }
    done
fi

log "========== DEPLOY MULAI =========="
log "branch $BRANCH | app $APP_PATH | php ${PHP_BIN:-TIDAK ADA} | home $HOME"

[ -n "$PHP_BIN" ] || fail "binary php tidak ditemukan"
[ -d "$APP_PATH/.git" ] || fail "tidak ada repo git di $APP_PATH"

cd "$APP_PATH" || fail "gagal cd $APP_PATH"

# Cadangkan .env di luar docroot; deploy tidak pernah menulis .env.
if [ -f "$BACKEND/.env" ]; then
    cp -f "$BACKEND/.env" "$STATE_DIR/env.latest" 2>/dev/null
    log ".env dicadangkan ke $STATE_DIR/env.latest"
else
    log "PERINGATAN: backend/.env belum ada"
fi

OLD_SHA="$(git rev-parse HEAD 2>/dev/null || echo none)"
log "SHA sebelum: $OLD_SHA"

git fetch --prune origin "$BRANCH" >> "$LOG_FILE" 2>&1 \
    || fail "git fetch gagal (repo private? set credential helper di hosting)"
git reset --hard "origin/$BRANCH" >> "$LOG_FILE" 2>&1 || fail "git reset gagal"

# Bersihkan file tak terlacak, kecuali runtime state.
git clean -fd -e .hosting -e backend/.env -e backend/vendor \
    -e backend/node_modules -e backend/storage -e backend/public/build \
    -e backend/public/storage >> "$LOG_FILE" 2>&1 || log "PERINGATAN: git clean gagal"

log "SHA sesudah: $(git rev-parse HEAD)"

[ -d "$BACKEND" ] || fail "folder backend tidak ada"

# ---------- composer ----------
if command -v composer >/dev/null 2>&1; then
    log "composer install ..."
    ( cd "$BACKEND" && composer install --no-dev --optimize-autoloader --no-interaction --no-scripts ) >> "$LOG_FILE" 2>&1 \
        || fail "composer install gagal"
elif [ -f "$BACKEND/composer.phar" ]; then
    log "composer.phar install ..."
    ( cd "$BACKEND" && "$PHP_BIN" composer.phar install --no-dev --optimize-autoloader --no-interaction --no-scripts ) >> "$LOG_FILE" 2>&1 \
        || fail "composer.phar install gagal"
else
    log "PERINGATAN: composer tidak tersedia, pakai vendor/ yang ada"
fi

( cd "$BACKEND" && "$PHP_BIN" artisan package:discover ) >> "$LOG_FILE" 2>&1 \
    || log "PERINGATAN: package:discover gagal"

# ---------- migrate + cache ----------
log "migrate ..."
( cd "$BACKEND" && "$PHP_BIN" artisan migrate --force ) >> "$LOG_FILE" 2>&1 || fail "migrate gagal"

[ -e "$BACKEND/public/storage" ] || {
    ( cd "$BACKEND" && ln -s ../storage/app/public public/storage ) && log "symlink public/storage dibuat"
}

( cd "$BACKEND" && "$PHP_BIN" artisan optimize:clear ) >> "$LOG_FILE" 2>&1 || log "PERINGATAN: optimize:clear gagal"
( cd "$BACKEND" && "$PHP_BIN" artisan config:cache ) >> "$LOG_FILE" 2>&1 || log "PERINGATAN: config:cache gagal"
( cd "$BACKEND" && "$PHP_BIN" artisan route:cache ) >> "$LOG_FILE" 2>&1 || log "PERINGATAN: route:cache gagal"

chmod -R 755 "$BACKEND/storage" "$BACKEND/bootstrap/cache" 2>/dev/null || true

log "========== DEPLOY SUKSES =========="
log "$OLD_SHA -> $(git rev-parse HEAD)"
exit 0
