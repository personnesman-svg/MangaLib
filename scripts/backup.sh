#!/usr/bin/env bash
# Резервное копирование MySQL и загруженных изображений в отдельный каталог с SHA256-манифестом.
# Запускай из корня проекта после настройки .env и работающих контейнеров.
# FIXED: INF-07 — .env читается как dotenv-данные allowlist-парсером; он никогда не исполняется через source/eval.
set -Eeuo pipefail
umask 077

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
ENV_FILE="$ROOT/.env"
if [[ ! -f "$ENV_FILE" ]]; then echo "Missing .env" >&2; exit 1; fi

 # Read only explicitly requested dotenv keys. Do not source .env: it is data, not a shell program.
env_value() {
    local wanted="$1"
    awk -v key="$wanted" '
        /^[[:space:]]*#/ || /^[[:space:]]*$/ { next }
        {
            line = $0
            sub(/^[[:space:]]*/, "", line)
            split(line, parts, "=")
            if (parts[1] != key) next

            value = substr(line, index(line, "=") + 1)
            sub(/[[:space:]]+#.*$/, "", value)
            sub(/^[[:space:]]+/, "", value)
            sub(/[[:space:]]+$/, "", value)

            if (value ~ /^".*"$/ || value ~ /^'\''.*'\''$/) {
                value = substr(value, 2, length(value) - 2)
            }

            print value
            exit
        }
    ' "$ENV_FILE"
}

APP_ENV="$(env_value APP_ENV)"
PREFIX="$(env_value VOLUME_PREFIX)"
BACKUP_DIR_VALUE="$(env_value BACKUP_DIR)"

APP_ENV="${APP_ENV:-local}"
PREFIX="${PREFIX:-manga-platform}"
if [[ ! "$PREFIX" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]]; then
    echo "VOLUME_PREFIX contains unsupported characters." >&2
    exit 1
fi

 # Select the same Compose files as the running deployment so the correct DB and uploads volumes are backed up.
if [[ "$APP_ENV" == "production" ]]; then
    DC=(docker compose -f docker-compose.yml -f docker-compose.prod.yml)
else
    DC=(docker compose)
fi

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
if [[ -n "$BACKUP_DIR_VALUE" ]]; then
    [[ "$BACKUP_DIR_VALUE" = /* ]] && BACKUP_ROOT="$BACKUP_DIR_VALUE" || BACKUP_ROOT="$ROOT/$BACKUP_DIR_VALUE"
else
    BACKUP_ROOT="$ROOT/backups"
fi

DEST="$BACKUP_ROOT/$STAMP"
mkdir -p "$DEST"
chmod 700 "$DEST"

 # --single-transaction keeps an InnoDB dump consistent without taking long write locks.
echo "Backing up MySQL..."
"${DC[@]}" exec -T db sh -c 'exec mysqldump --single-transaction --routines --triggers -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > "$DEST/database.sql"

 # Read the named uploads volume read-only; the backup container cannot mutate production files.
echo "Backing up manga uploads..."
docker run --rm \
    -v "${PREFIX}_manga_uploads:/data:ro" \
    -v "$DEST:/backup" \
    alpine:3.21 sh -c 'tar czf /backup/uploads.tar.gz -C /data .'

test -s "$DEST/database.sql"
test -s "$DEST/uploads.tar.gz"
 # Store checksums beside both archives so a restore operator can detect corruption before extraction.
sha256sum "$DEST/database.sql" "$DEST/uploads.tar.gz" > "$DEST/SHA256SUMS"

echo "Backup created: $DEST"
echo "Copy this directory off the VPS and test restores periodically."
