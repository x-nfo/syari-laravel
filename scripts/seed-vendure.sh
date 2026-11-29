#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

load_env() {
    [[ -f .env ]] || return 0
    local key val line
    while IFS= read -r line || [[ -n "$line" ]]; do
        line="${line#export }"
        key="${line%%=*}"
        case "$key" in
            VENDURE_* | LEGACY_VENDURE_SEED) ;;
            *) continue ;;
        esac
        val="${line#*=}"
        val="${val%\"}" val="${val#\"}"
        val="${val%\'}" val="${val#\'}"
        if [[ -z "${!key+x}" ]]; then
            export "$key=$val"
        fi
    done < .env
}

load_env

: "${VENDURE_DB_HOST:=127.0.0.1}"
: "${VENDURE_DB_PORT:=5432}"
: "${VENDURE_DB_DATABASE:=backend_vendure}"
: "${VENDURE_DB_USERNAME:=postgres}"
: "${VENDURE_DB_PASSWORD:=}"
: "${VENDURE_DB_SCHEMA:=public}"
: "${VENDURE_DB_SSLMODE:=disable}"

export VENDURE_DB_HOST VENDURE_DB_PORT VENDURE_DB_DATABASE \
    VENDURE_DB_USERNAME VENDURE_DB_PASSWORD VENDURE_DB_SCHEMA \
    VENDURE_DB_SSLMODE
export LEGACY_VENDURE_SEED=true

LEGACY_CONTAINER="${VENDURE_LEGACY_CONTAINER:-karima-vendure-legacy}"
LEGACY_VOLUME="${VENDURE_LEGACY_VOLUME:-karima_vendure_legacy_data}"
LEGACY_IMAGE="${VENDURE_LEGACY_IMAGE:-postgres:18-alpine}"
LEGACY_DUMP="${VENDURE_LEGACY_DUMP:-}"

CACHE="${XDG_CACHE_HOME:-$HOME/.cache}/karima/php-pgsql"
PHP_CMD=(php)

provision_pgsql() {
    if ! command -v apt-get >/dev/null 2>&1 || ! command -v dpkg >/dev/null 2>&1; then
        echo "pdo_pgsql is missing and apt-get/dpkg are unavailable." >&2
        echo "Install the PHP pgsql extension manually, then re-run." >&2
        exit 1
    fi

    local phpver tmp deb
    phpver="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
    tmp="$(mktemp -d)"
    mkdir -p "$CACHE"

    echo "Provisioning pdo_pgsql for PHP $phpver into $CACHE..." >&2
    (
        cd "$tmp"
        apt-get download "php${phpver}-pgsql" libpq5 >/dev/null
    ) || {
        rm -rf "$tmp"
        echo "Failed to download the pgsql packages." >&2
        exit 1
    }

    for deb in "$tmp"/*.deb; do
        dpkg -x "$deb" "$CACHE"
    done
    rm -rf "$tmp"
}

ensure_pgsql() {
    if php -m | grep -qi pdo_pgsql; then
        return
    fi

    if [[ -z "$(find "$CACHE" -name 'pdo_pgsql.so' -print -quit 2>/dev/null)" ]]; then
        provision_pgsql
    fi

    local pdo_so pgsql_so libpq
    pdo_so="$(find "$CACHE" -name 'pdo_pgsql.so' -print -quit 2>/dev/null)"
    if [[ -z "$pdo_so" ]]; then
        echo "Unable to locate pdo_pgsql.so after provisioning." >&2
        exit 1
    fi
    PHP_CMD+=(-d "extension=$pdo_so")

    pgsql_so="$(find "$CACHE" -name 'pgsql.so' -print -quit 2>/dev/null)"
    if [[ -n "$pgsql_so" ]]; then
        PHP_CMD+=(-d "extension=$pgsql_so")
    fi

    libpq="$(find "$CACHE" -name 'libpq.so.5*' -print -quit 2>/dev/null)"
    if [[ -n "$libpq" ]]; then
        export LD_LIBRARY_PATH="$(dirname "$libpq")${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
    fi
}

legacy_has_data() {
    "${PHP_CMD[@]}" -r '
try {
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s;connect_timeout=3", $argv[1], $argv[2], $argv[3]);
    $pdo = new PDO($dsn, $argv[4], $argv[5], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $count = (int) $pdo->query("select count(*) from product")->fetchColumn();
} catch (Throwable $e) {
    exit(1);
}
exit($count > 0 ? 0 : 1);
' "$VENDURE_DB_HOST" "$VENDURE_DB_PORT" "$VENDURE_DB_DATABASE" "$VENDURE_DB_USERNAME" "$VENDURE_DB_PASSWORD"
}

find_dump() {
    if [[ -n "$LEGACY_DUMP" && -f "$LEGACY_DUMP" ]]; then
        printf '%s\n' "$LEGACY_DUMP"
        return
    fi
    find "$ROOT/Agents/Database" -maxdepth 1 -type f -name '*.sql' 2>/dev/null | sort | tail -n 1
}

container_publishes_port() {
    local published
    published="$(docker port "$LEGACY_CONTAINER" 5432/tcp 2>/dev/null | head -n 1 || true)"
    [[ "$published" == *":${VENDURE_DB_PORT}" ]]
}

start_legacy_container() {
    if docker ps -a --format '{{.Names}}' | grep -qx "$LEGACY_CONTAINER"; then
        docker start "$LEGACY_CONTAINER" >/dev/null
        if ! container_publishes_port; then
            echo "Container $LEGACY_CONTAINER does not publish port $VENDURE_DB_PORT." >&2
            echo "Remove it (docker rm -f $LEGACY_CONTAINER) or set VENDURE_DB_PORT accordingly." >&2
            exit 1
        fi
        return
    fi

    local password_args=(-e "POSTGRES_PASSWORD=$VENDURE_DB_PASSWORD")
    if [[ -z "$VENDURE_DB_PASSWORD" ]]; then
        password_args=(-e POSTGRES_HOST_AUTH_METHOD=trust)
    fi

    docker run -d --name "$LEGACY_CONTAINER" \
        -e "POSTGRES_USER=$VENDURE_DB_USERNAME" \
        "${password_args[@]}" \
        -e "POSTGRES_DB=$VENDURE_DB_DATABASE" \
        -p "127.0.0.1:${VENDURE_DB_PORT}:5432" \
        -v "$LEGACY_VOLUME:/var/lib/postgresql" \
        --restart unless-stopped \
        "$LEGACY_IMAGE" >/dev/null
}

restore_dump() {
    local dump
    dump="$(find_dump)"
    if [[ -z "$dump" || ! -f "$dump" ]]; then
        echo "Legacy Vendure DB is empty and no dump was found." >&2
        echo "Place a dump under Agents/Database/ or set VENDURE_LEGACY_DUMP." >&2
        exit 1
    fi

    if ! command -v docker >/dev/null 2>&1; then
        echo "Legacy Vendure DB is empty at $VENDURE_DB_HOST:$VENDURE_DB_PORT and docker is required to restore it." >&2
        exit 1
    fi

    if [[ "$VENDURE_DB_HOST" != "127.0.0.1" && "$VENDURE_DB_HOST" != "localhost" ]]; then
        echo "Legacy Vendure DB at $VENDURE_DB_HOST is empty; remote restore is not supported." >&2
        exit 1
    fi

    echo "Restoring legacy Vendure data from $dump..." >&2
    start_legacy_container

    local i
    for i in $(seq 1 60); do
        if docker exec "$LEGACY_CONTAINER" pg_isready -U "$VENDURE_DB_USERNAME" -d postgres >/dev/null 2>&1; then
            break
        fi
        sleep 1
    done
    if ! docker exec "$LEGACY_CONTAINER" pg_isready -U "$VENDURE_DB_USERNAME" -d postgres >/dev/null 2>&1; then
        echo "PostgreSQL in $LEGACY_CONTAINER did not become ready." >&2
        exit 1
    fi

    if ! docker exec "$LEGACY_CONTAINER" psql -U "$VENDURE_DB_USERNAME" -d postgres -tAc \
        "select 1 from pg_database where datname='$VENDURE_DB_DATABASE'" | grep -q 1; then
        docker exec "$LEGACY_CONTAINER" createdb -U "$VENDURE_DB_USERNAME" "$VENDURE_DB_DATABASE"
    fi

    docker cp "$dump" "$LEGACY_CONTAINER:/tmp/legacy.dump"
    docker exec "$LEGACY_CONTAINER" pg_restore -U "$VENDURE_DB_USERNAME" -d "$VENDURE_DB_DATABASE" \
        --no-owner --no-privileges --clean --if-exists /tmp/legacy.dump \
        || echo "pg_restore reported recoverable issues; verifying row counts..." >&2

    if ! legacy_has_data; then
        echo "Restore finished but the product table is still empty." >&2
        exit 1
    fi
    echo "Legacy Vendure data restored." >&2
}

ensure_pgsql

if ! legacy_has_data; then
    restore_dump
fi

"${PHP_CMD[@]}" artisan db:seed --class='Database\Seeders\LegacyVendureSeeder' --force
