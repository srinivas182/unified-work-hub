# Backups and restores

Three layers, from fastest to most independent ([ADR-0021](../adr/0021-hq-console-packages-and-production-cell.md)):

1. **Point-in-time recovery** (DigitalOcean managed PostgreSQL, 7 days): restore to any minute. Recovery point ≤ 5 minutes.
2. **Provider daily backups** (7 days).
3. **Our nightly copy** (`uwh-db-backup` CronJob, 02:15 SAST): `pg_dump --format=custom`, encrypted with `age` to the HQ public key, uploaded to the backups bucket in **another region** (`ams3`), kept **35 days** (bucket lifecycle). Only HQ holds the private key, so a leaked bucket reveals nothing.

Files (Spaces) have versioning on; logos are rebuilt from the database if needed.

## Restore a cell's database from our copy

```bash
# On an HQ laptop with the age private key (never on a server)
aws s3 cp s3://uwh-prod-za-1-backups/za-1/2026/12/22/uwh-za-1-….dump.age . --endpoint-url https://ams3.digitaloceanspaces.com
age --decrypt -i ~/.config/uwh/backup.key uwh-za-1-….dump.age > restore.dump
# Into a NEW database cluster first, never over the live one
pg_restore --no-owner --role=uwh_owner --dbname "$RESTORE_DATABASE_URL" restore.dump
```

Then run the application role script (`infra/docker/postgres/init/01-roles.sh` equivalent), point a staging deployment at it, and check sign-in, the audit log and row-level security (`php artisan test --filter=Isolation` against it).

## Monthly restore test

First Monday of each month, HQ restores last night's copy into a temporary cluster, runs the checks above, records the time taken (target: under 4 hours end to end) in the HQ audit log, and deletes the temporary cluster.
