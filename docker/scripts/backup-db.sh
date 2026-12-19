#!/bin/sh
set -eu

SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
PROJECT_ROOT=$(CDPATH= cd -- "$SCRIPT_DIR/../.." && pwd)
ENV_FILE="${ENV_FILE:-$PROJECT_ROOT/.env}"
CONTAINER_NAME="${CONTAINER_NAME:-rses_cms_db}"
BACKUP_DIR="${BACKUP_DIR:-$PROJECT_ROOT/docker/backups}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"

read_env_var() {
    key="$1"
    if [ ! -f "$ENV_FILE" ]; then
        return 0
    fi
    awk -v k="$key" '
        /^[[:space:]]*#/ || /^[[:space:]]*$/ { next }
        {
            sub(/\r$/, "")
            line = $0
            sub(/^[[:space:]]*export[[:space:]]+/, "", line)
            idx = index(line, "=")
            if (idx == 0) next
            name = substr(line, 1, idx - 1)
            gsub(/^[[:space:]]+|[[:space:]]+$/, "", name)
            if (name == k) {
                val = substr(line, idx + 1)
                gsub(/^[[:space:]]+|[[:space:]]+$/, "", val)
                if ((val ~ /^".*"$/) || (val ~ /^\x27.*\x27$/)) {
                    val = substr(val, 2, length(val) - 2)
                }
                found = val
            }
        }
        END { if (found != "") print found }
    ' "$ENV_FILE"
}

DB_DATABASE="${DB_DATABASE:-$(read_env_var DB_DATABASE)}"
DB_USERNAME="${DB_USERNAME:-$(read_env_var DB_USERNAME)}"

if [ -z "$DB_DATABASE" ] || [ -z "$DB_USERNAME" ]; then
    echo "ERROR: DB_DATABASE atau DB_USERNAME tidak ditemukan (periksa $ENV_FILE)." >&2
    exit 1
fi

case "$RETENTION_DAYS" in
    ''|*[!0-9]*)
        echo "ERROR: RETENTION_DAYS harus berupa bilangan bulat non-negatif." >&2
        exit 1
        ;;
esac

if ! docker inspect -f '{{.State.Running}}' "$CONTAINER_NAME" 2>/dev/null | grep -q '^true$'; then
    echo "ERROR: Container database '$CONTAINER_NAME' tidak berjalan." >&2
    exit 1
fi

if ! docker exec "$CONTAINER_NAME" pg_isready -U "$DB_USERNAME" -d "$DB_DATABASE" >/dev/null 2>&1; then
    echo "ERROR: PostgreSQL di container '$CONTAINER_NAME' belum siap menerima koneksi." >&2
    exit 1
fi

mkdir -p "$BACKUP_DIR"

TIMESTAMP=$(date +%Y%m%d_%H%M%S)
TARGET_BASE="cms_${DB_DATABASE}_${TIMESTAMP}.dump"
TMP_FILE="$BACKUP_DIR/.${TARGET_BASE}.tmp"
FINAL_FILE="$BACKUP_DIR/${TARGET_BASE}"
CHECKSUM_FILE="${FINAL_FILE}.sha256"

cleanup_tmp() {
    rm -f "$TMP_FILE"
}
trap cleanup_tmp EXIT HUP INT TERM

echo "Memulai backup database '$DB_DATABASE' dari container '$CONTAINER_NAME'..."
docker exec -i "$CONTAINER_NAME" pg_dump -U "$DB_USERNAME" -d "$DB_DATABASE" -Fc --no-owner --no-acl > "$TMP_FILE"

if [ ! -s "$TMP_FILE" ]; then
    echo "ERROR: Hasil pg_dump kosong." >&2
    exit 1
fi

if ! docker exec -i "$CONTAINER_NAME" pg_restore --list < "$TMP_FILE" >/dev/null 2>&1; then
    echo "ERROR: Verifikasi pg_restore --list gagal. Backup dibatalkan." >&2
    exit 1
fi

mv "$TMP_FILE" "$FINAL_FILE"
chmod 600 "$FINAL_FILE" 2>/dev/null || true

if command -v sha256sum >/dev/null 2>&1; then
    (cd "$BACKUP_DIR" && sha256sum "$TARGET_BASE" > "${TARGET_BASE}.sha256")
elif command -v shasum >/dev/null 2>&1; then
    (cd "$BACKUP_DIR" && shasum -a 256 "$TARGET_BASE" > "${TARGET_BASE}.sha256")
elif command -v openssl >/dev/null 2>&1; then
    HASH_VAL=$(openssl dgst -sha256 "$FINAL_FILE" | awk '{print $NF}')
    printf '%s  %s\n' "$HASH_VAL" "$TARGET_BASE" > "$CHECKSUM_FILE"
fi

if [ -f "$CHECKSUM_FILE" ]; then
    chmod 600 "$CHECKSUM_FILE" 2>/dev/null || true
fi

if [ "$RETENTION_DAYS" -gt 0 ]; then
    find "$BACKUP_DIR" -maxdepth 1 -type f \( -name 'cms_*.dump' -o -name 'cms_*.dump.sha256' \) -mtime +"$RETENTION_DAYS" -delete 2>/dev/null || true
fi

echo "Backup berhasil & terverifikasi: $FINAL_FILE"
