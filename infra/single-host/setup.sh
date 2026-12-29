#!/usr/bin/env bash
# Creates the secrets and settings for the single-server test environment.
# Run once from infra/single-host:  ./setup.sh unifiedworkhub.co.za
# It never overwrites existing files, so secrets are not lost by running it again.
set -euo pipefail
cd "$(dirname "$0")"

DOMAIN="${1:?usage: ./setup.sh <platform domain, e.g. unifiedworkhub.co.za>}"
# Cell keys look like za-1 (two letters, a dash, a number).
CELL="${UWH_CELL:-za-1}"

for f in .env cell.env cp.env; do
  if [ -e "$f" ]; then echo "$f already exists; nothing changed. Delete the three files to start again."; exit 1; fi
done

rand() { openssl rand -hex "${1:-24}"; }
b64() { openssl rand -base64 32; }

PG_OWNER=$(rand); PG_APP=$(rand); PG_BACKUP=$(rand); VALKEY=$(rand)
EDGE_KEY=$(rand 32); DATA_KEK=$(b64); FINDER_KEY=$(rand 32)
REVERB_ID=$(shuf -i 100000-999999 -n 1); REVERB_KEY=$(rand 16); REVERB_SECRET=$(rand 32)

umask 077

cat > .env <<EOF
# Used by compose.yml. Keep this file private.
UWH_DOMAIN=${DOMAIN}
POSTGRES_OWNER_PASSWORD=${PG_OWNER}
POSTGRES_APP_PASSWORD=${PG_APP}
POSTGRES_BACKUP_PASSWORD=${PG_BACKUP}
VALKEY_PASSWORD=${VALKEY}
# Paste the token from Cloudflare Zero Trust → Networks → Tunnels (README step 3).
CF_TUNNEL_TOKEN=
EOF

common() {
cat <<EOF
APP_NAME="Unified Work Hub"
APP_ENV=staging
APP_DEBUG=false
APP_KEY=base64:$(b64)
LOG_CHANNEL=stderr
LOG_LEVEL=info
UWH_PLATFORM_DOMAIN=${DOMAIN}
UWH_WEB_SCHEME=https
UWH_CELL=${CELL}

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_USERNAME=uwh_app
DB_PASSWORD=${PG_APP}
DB_OWNER_USERNAME=uwh_owner
DB_OWNER_PASSWORD=${PG_OWNER}
DB_SSLMODE=disable

REDIS_CLIENT=phpredis
REDIS_HOST=valkey
REDIS_PORT=6379
REDIS_PASSWORD=${VALKEY}
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=redis
FILESYSTEM_DISK=local

# No Cloudflare Worker edge on this server: the router does its routing, so the signed
# edge headers are not required. The key still signs inbound email and "Report it" links.
UWH_EDGE_REQUIRE_SIGNATURE=false
UWH_EDGE_REQUIRE_CLIENT=false
UWH_EDGE_KEY=${EDGE_KEY}

# Every email lands in Mailpit (README: "Reading the emails").
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_FROM_ADDRESS=no-reply@${DOMAIN}

# Off on this small server (about 1.5 GB of memory); production runs ClamAV.
UWH_CLAMAV_HOST=

# Test servers only: this fixed code works instead of an authenticator app. Production ignores it.
UWH_TEST_TWO_FACTOR_CODE=123456
EOF
}

{ common
cat <<EOF
APP_URL=https://app.${DOMAIN}
UWH_ROLE=cell
UWH_DATA_KEK=${DATA_KEK}
UWH_CONTROL_PLANE_URL=http://cp-web:8080
# Printed by "uwh:cell:register" on the control plane (README step 5).
UWH_CONTROL_PLANE_KEY=
UWH_SECURITY_ALERTS=control-plane
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=${REVERB_ID}
REVERB_APP_KEY=${REVERB_KEY}
REVERB_APP_SECRET=${REVERB_SECRET}
REVERB_HOST=cell-reverb
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_UPSTREAM=cell-reverb:8080
UWH_BRAND_DISK=brand
UWH_ATTACHMENTS_DISK=local
EOF
} > cell.env

{ common
cat <<EOF
APP_URL=https://hq.${DOMAIN}
UWH_ROLE=control-plane
DB_DATABASE=uwh_cp
UWH_FINDER_KEY=${FINDER_KEY}
BROADCAST_CONNECTION=log
EOF
} > cp.env
# The cell's database name is the default (uwh).

chmod 600 .env cell.env cp.env
echo "Done: .env, cell.env and cp.env created for ${DOMAIN} (cell ${CELL})."
echo "Next: paste the Cloudflare tunnel token into .env (CF_TUNNEL_TOKEN=...)."
