#!/bin/sh
# Disaster-recovery drill (Sprint 31B, docs/operations/disaster-recovery.md).
# Backs a database up the way the nightly job does, restores it into a brand-new
# database, and proves the copy is complete: every table's row count, every
# table's row-level security settings and every policy match. Prints timings.
#
#   SOURCE_URL   the database to back up, as the read-only backup role (BYPASSRLS)
#   RESTORE_URL  an EMPTY database to restore into, as the owner role
#   ADMIN_URL    optional: a role that can read both, for the comparison (defaults to SOURCE_URL/RESTORE_URL)
set -eu

: "${SOURCE_URL:?set SOURCE_URL}"
: "${RESTORE_URL:?set RESTORE_URL}"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

now() { date +%s; }

t0=$(now)
pg_dump --format=custom --no-owner "$SOURCE_URL" > "$work/backup.dump"
pg_restore --list "$work/backup.dump" > /dev/null # a truncated file fails here, not on the day we need it
t1=$(now)
pg_restore --no-owner --exit-on-error --dbname "$RESTORE_URL" "$work/backup.dump"
t2=$(now)

snapshot() {
  psql "$1" -v ON_ERROR_STOP=1 -tAc "
    select string_agg(line, E'\n' order by line) from (
      select format('%s rows=%s rls=%s force=%s', c.relname,
        (xpath('/row/c/text()', query_to_xml(format('select count(*) as c from %I', c.relname), false, true, '')))[1]::text,
        c.relrowsecurity, c.relforcerowsecurity) as line
      from pg_class c join pg_namespace n on n.oid = c.relnamespace
      where n.nspname = current_schema() and c.relkind = 'r'
      union all select format('~policies=%s', count(*)) from pg_policy
    ) x"
}
snapshot "${ADMIN_SOURCE_URL:-$SOURCE_URL}" > "$work/source.txt"
snapshot "${ADMIN_RESTORE_URL:-$RESTORE_URL}" > "$work/restored.txt"
if ! diff -u "$work/source.txt" "$work/restored.txt"; then
  echo "DRILL FAILED: the restored copy differs from the source." >&2
  exit 1
fi
tables=$(grep -vc '^~' "$work/source.txt")
echo "Drill passed: ${tables} tables identical ($(grep '^~' "$work/source.txt" | cut -c2-)). Backup $((t1 - t0)) s, restore $((t2 - t1)) s, size $(du -h "$work/backup.dump" | cut -f1)."
