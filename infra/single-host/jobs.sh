#!/usr/bin/env bash
# Named jobs on the single-host test server, run through deploy.sh by GitHub Actions ("Server job")
# with the same SSH key, which can't run anything else. Only the jobs below exist; secrets arrive on
# standard input (one line), never as arguments, and are never printed or logged.
set -euo pipefail

REPO_DIR="${UWH_REPO_DIR:-/opt/uwh}"
STACK_DIR="$REPO_DIR/infra/single-host"
LOG_DIR="/var/log/uwh"
mkdir -p "$LOG_DIR"
job="${1:-}"
if ! [[ "$job" =~ ^[a-z][a-z-]{1,40}$ ]]; then
  echo "Unknown job. Jobs: status, sample-password, sample-group-owner, email-worker-key, email-check, inbox-addresses, sample-packages, hq-packages, refresh-entitlements, queue-check." >&2
  exit 64
fi
echo "=== Job '$job' started $(date -u +%FT%TZ)" >> "$LOG_DIR/jobs.log"

# Not in the middle of a deploy.
exec 9>/var/lock/uwh-deploy.lock
flock -w 900 9 || { echo "A deploy is still running; try again later."; exit 75; }
cd "$STACK_DIR"

read_secret() {
  local value
  IFS= read -r value || true
  if [ -z "$value" ]; then
    echo "This job needs its secret on standard input; none came." >&2
    exit 65
  fi
  printf '%s' "$value"
}

case "$job" in
  status)
    # What's running, and whether both sides answer.
    echo "Code: $(git -C "$REPO_DIR" log -1 --format='%h %s (%cr)')"
    docker compose ps --format 'table {{.Service}}\t{{.State}}\t{{.Status}}'
    for svc in cell-web cp-web; do
      if docker compose exec -T "$svc" wget -qO- http://127.0.0.1:8080/api/v1/health >/dev/null 2>&1; then
        echo "$svc: healthy"
      else
        echo "$svc: NOT answering"
      fi
    done
    ;;

  sample-password)
    # One known password for the sample acceptance accounts (@example.invalid only; never production).
    UWH_SAMPLE_PASSWORD="$(read_secret)"
    export UWH_SAMPLE_PASSWORD
    docker compose exec -T -e UWH_SAMPLE_PASSWORD cell-web php artisan uwh:acceptance-workspace:password </dev/null
    unset UWH_SAMPLE_PASSWORD
    ;;

  sample-group-owner)
    # Adds Muzi Sample (muzi.sample@example.invalid) as group owner of the acceptance workspace,
    # with the sample accounts' password; again just resets it. Never production (the command refuses).
    UWH_SAMPLE_PASSWORD="$(read_secret)"
    export UWH_SAMPLE_PASSWORD
    docker compose exec -T -e UWH_SAMPLE_PASSWORD cell-web php artisan uwh:acceptance-workspace:group-owner </dev/null
    unset UWH_SAMPLE_PASSWORD
    ;;

  email-worker-key)
    # Gives the Cloudflare email worker the edge key from cell.env, so the key never leaves this server.
    token="$(read_secret)"
    edge_key="$(grep -E '^UWH_EDGE_KEY=' "$STACK_DIR/cell.env" | head -1 | cut -d= -f2-)"
    if ! [[ "$edge_key" =~ ^[A-Za-z0-9+/=_-]{32,}$ ]]; then
      echo "UWH_EDGE_KEY in cell.env is missing or unexpected." >&2
      exit 66
    fi
    account="$(curl -fsS -H "Authorization: Bearer $token" https://api.cloudflare.com/client/v4/accounts \
      | grep -oE '"id":"[a-f0-9]{32}"' | head -1 | cut -d'"' -f4)"
    if [ -z "$account" ]; then
      echo "Cloudflare didn't accept the token, or it can't see an account." >&2
      exit 67
    fi
    printf '{"name":"EDGE_KEY","text":"%s","type":"secret_text"}' "$edge_key" \
      | curl -fsS -o /dev/null -X PUT -H "Authorization: Bearer $token" -H 'Content-Type: application/json' --data @- \
        "https://api.cloudflare.com/client/v4/accounts/$account/workers/scripts/uwh-email/secrets"
    unset token edge_key
    echo "The email worker has the edge key."
    ;;

  email-check)
    # Read-only: inbound email reaching this server in the last 48 hours (counts and refusals; no email contents).
    logs="$(docker compose logs --since 48h --no-color cell-web 2>&1 || true)"
    echo "Delivered to an inbox: $(printf '%s\n' "$logs" | grep -c '"result":"delivered"' || true)"
    echo "Refused (unknown or paused address): $(printf '%s\n' "$logs" | grep -c '"result":"refused"' || true)"
    echo "Refused signatures from the email worker: $(printf '%s\n' "$logs" | grep 'internal-request.refused' | grep -c 'inbox/inbound' || true)"
    printf '%s\n' "$logs" | grep -E 'inbox.inbound|internal-request.refused' | tail -8 | sed -E 's/^[^|]*\| //' | cut -c1-220
    ;;

  inbox-addresses)
    # Gives every workspace and company its readable email address (ADR-0162); safe to run again.
    docker compose exec -T cell-web php artisan uwh:inbox:readable-addresses </dev/null
    ;;

  sample-packages)
    # Starter, Growth and Business on sale with the 30-day trial (never production; safe to run again).
    docker compose exec -T cp-web php artisan uwh:hq:sample-packages </dev/null
    ;;

  refresh-entitlements)
    # Sends every workspace its package again (modules, limits, AI credits); safe to run again.
    docker compose exec -T cp-web php artisan hq:refresh-entitlements </dev/null
    ;;

  queue-check)
    # Read-only: what the background workers did in the last 3 hours and which jobs failed.
    # Job names and error lines only; email addresses and long numbers are masked (the log is public).
    mask() { sed -E 's/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/[email]/g; s/[0-9]{9,}/[number]/g' | cut -c1-240; }
    for svc in cell-worker cp-worker; do
      echo "=== $svc: last 3 hours"
      docker compose logs --since 3h --no-color "$svc" 2>&1 | grep -E 'RUNNING|DONE|FAIL|Exception|Error' | tail -40 | mask || true
    done
    for svc in cell-web cp-web; do
      echo "=== $svc: failed jobs"
      docker compose exec -T "$svc" php artisan queue:failed </dev/null 2>&1 | tail -25 | mask || true
    done
    ;;

  hq-packages)
    # Read-only: the packages as HQ's Packages page receives them (names, prices, modules; no personal data).
    docker compose exec -T cp-web php artisan uwh:hq:packages </dev/null
    ;;

  *)
    echo "Unknown job '$job'. Jobs: status, sample-password, sample-group-owner, email-worker-key, email-check, inbox-addresses, sample-packages, hq-packages." >&2
    exit 64
    ;;
esac
echo "=== Job '$job' finished $(date -u +%FT%TZ)" >> "$LOG_DIR/jobs.log"
