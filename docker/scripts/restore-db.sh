#!/bin/sh
set -eu

SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
PROJECT_ROOT=$(CDPATH= cd -- "$SCRIPT_DIR/../.." && pwd)
ENV_FILE="${ENV_FILE:-$PROJECT_ROOT/.env}"
CONTAINER_NAME="${CONTAINER_NAME:-rses_cms_db}"

ASSUME_YES=0
DUMP_FILE=""

for arg in "$@"; do
    case "$arg" in
        --yes)
            ASSUME_YES=1
            ;;
        -h|--help)
            echo "Penggunaan: $0 [--yes] <path/to/backup.dump>"
            exit 0
            ;;
        *)
            if [ -z "$DUMP_FILE" ]; then
                DUMP_FILE="$arg"
            else
                echo "ERROR: Argumen tidak dikenal: $arg" >&2
                exit 1
            fi
            ;;
    esac
done

if [ -z "$DUMP_FILE" ] || [ ! -f "$DUMP_FILE" ]; then
    echo "ERROR: File backup tidak ditemukan. Penggunaan: $0 [--yes] <path/to/backup.dump>" >&2
    exit 1
fi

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

CHECKSUM_FILE="${DUMP_FILE}.sha256"
if [ -f "$CHECKSUM_FILE" ]; then
    echo "Memverifikasi checksum SHA-256..."
    EXPECTED_HASH=$(awk '{print $1; exit}' "$CHECKSUM_FILE")
    ACTUAL_HASH=""
    if command -v sha256sum >/dev/null 2>&1; then
        ACTUAL_HASH=$(sha256sum "$DUMP_FILE" | awk '{print $1}')
    elif command -v shasum >/dev/null 2>&1; then
        ACTUAL_HASH=$(shasum -a 256 "$DUMP_FILE" | awk '{print $1}')
    elif command -v openssl >/dev/null 2>&1; then
        ACTUAL_HASH=$(openssl dgst -sha256 "$DUMP_FILE" | awk '{print $NF}')
    fi

    if [ -n "$ACTUAL_HASH" ] && [ "$EXPECTED_HASH" != "$ACTUAL_HASH" ]; then
        echo "ERROR: Checksum SHA-256 tidak cocok! Expected=$EXPECTED_HASH Actual=$ACTUAL_HASH" >&2
        exit 1
    fi
fi

if ! docker inspect -f '{{.State.Running}}' "$CONTAINER_NAME" 2>/dev/null | grep -q '^true$'; then
    echo "ERROR: Container database '$CONTAINER_NAME' tidak berjalan." >&2
    exit 1
fi

if ! docker exec "$CONTAINER_NAME" pg_isready -U "$DB_USERNAME" -d "$DB_DATABASE" >/dev/null 2>&1; then
    echo "ERROR: PostgreSQL di container '$CONTAINER_NAME' belum siap menerima koneksi." >&2
    exit 1
fi

if ! docker exec -i "$CONTAINER_NAME" pg_restore --list < "$DUMP_FILE" >/dev/null 2>&1; then
    echo "ERROR: File backup '$DUMP_FILE' bukan arsip pg_restore yang valid." >&2
    exit 1
fi

if [ "$ASSUME_YES" -ne 1 ]; then
    printf "PERINGATAN: Operasi ini akan menimpa seluruh data pada database '%s'!\n" "$DB_DATABASE"
    printf "Ketik ulang nama database '%s' untuk melanjutkan: " "$DB_DATABASE"
    IFS= read -r CONFIRM_DB
    if [ "$CONFIRM_DB" != "$DB_DATABASE" ]; then
        echo "Konfirmasi tidak cocok. Restore dibatalkan." >&2
        exit 1
    fi
fi

echo "Memulai restore ke database '$DB_DATABASE' dari '$DUMP_FILE'..."
docker exec -i "$CONTAINER_NAME" pg_restore \
    -U "$DB_USERNAME" \
    -d "$DB_DATABASE" \
    --clean \
    --if-exists \
    --no-owner \
    --no-acl \
    --single-transaction < "$DUMP_FILE"

echo "Restore database '$DB_DATABASE' selesai."
