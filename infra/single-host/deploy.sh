#!/usr/bin/env bash
# Deploys the latest main on the single-host test server, and rolls back if it doesn't come up healthy.
# Run by GitHub Actions over SSH (a key that can run only this script), or by hand: sudo /opt/uwh/infra/single-host/deploy.sh
#
# The key's forced command passes what the caller asked for in SSH_ORIGINAL_COMMAND:
#   deploy          deploy the latest main (the default)
#   job <name>      run one of the named jobs in jobs.sh (a fixed list; anything else is refused)
set -euo pipefail

request="${SSH_ORIGINAL_COMMAND:-deploy}"
case "$request" in
  deploy) ;;
  "job "*)
    exec "$(dirname "$(readlink -f "$0")")/jobs.sh" "${request#job }"
    ;;
  *)
    echo "Unknown request. This key can only deploy or run a named job." >&2
    exit 64
    ;;
esac

REPO_DIR="${UWH_REPO_DIR:-/opt/uwh}"
STACK_DIR="$REPO_DIR/infra/single-host"
LOG_DIR="/var/log/uwh"
mkdir -p "$LOG_DIR"
exec > >(tee -a "$LOG_DIR/deploy.log") 2>&1

# One deploy at a time.
exec 9>/var/lock/uwh-deploy.lock
flock -n 9 || { echo "Another deploy is running; this one stops."; exit 75; }

cd "$REPO_DIR"
echo "=== Deploy started $(date -u +%FT%TZ)"
previous="$(git rev-parse HEAD)"
git fetch --quiet origin main
target="$(git rev-parse origin/main)"
if [ "$previous" = "$target" ] && [ "${1:-}" != "--force" ]; then
  echo "Already on $target. Nothing to do."
  exit 0
fi
echo "From $previous to $target"

healthy() {
  for _ in $(seq 1 36); do
    if docker compose exec -T cell-web wget -qO- http://127.0.0.1:8080/api/v1/health >/dev/null 2>&1 \
      && docker compose exec -T cp-web wget -qO- http://127.0.0.1:8080/api/v1/health >/dev/null 2>&1; then
      return 0
    fi
    sleep 5
  done
  return 1
}

release() {
  # Server-only files (.env, cell.env, cp.env) are not tracked, so a hard reset leaves them alone.
  git reset --quiet --hard "$1"
  cd "$STACK_DIR"
  docker compose build cell-web
  docker compose up -d --remove-orphans
}

release "$target"
if healthy; then
  docker image prune -f >/dev/null || true
  echo "=== Deployed $target, healthy. $(date -u +%FT%TZ)"
  exit 0
fi

echo "!!! $target did not become healthy. Rolling back to $previous."
docker compose logs --tail=80 cell-web cp-web cell-migrate cp-migrate || true
cd "$REPO_DIR"
# Migrations are backward-compatible (expand, then contract later), so the previous code runs on the new schema.
release "$previous"
if healthy; then
  echo "=== Rolled back to $previous, healthy."
else
  echo "!!! Rollback is not healthy either. Look at: docker compose logs"
fi
exit 1
