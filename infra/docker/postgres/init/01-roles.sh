#!/bin/sh
# Creates the two database roles used by the platform (see docs/architecture/tenancy-and-isolation.md):
#   uwh_owner  - owns the schema and runs migrations (created by the image)
#   uwh_app    - used by the running application; cannot bypass row-level security
#   uwh_backup - read-only, for the nightly backup; BYPASSRLS because forced row-level
#                security stops every other role reading the tables (Sprint 31B)
set -eu
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<SQL
CREATE ROLE uwh_app LOGIN PASSWORD '${UWH_APP_PASSWORD}' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
GRANT CONNECT ON DATABASE ${POSTGRES_DB} TO uwh_app;
GRANT USAGE ON SCHEMA public TO uwh_app;
ALTER DEFAULT PRIVILEGES FOR ROLE ${POSTGRES_USER} IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO uwh_app;
ALTER DEFAULT PRIVILEGES FOR ROLE ${POSTGRES_USER} IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO uwh_app;
CREATE ROLE uwh_backup LOGIN PASSWORD '${UWH_BACKUP_PASSWORD:-${UWH_APP_PASSWORD}-backup}' NOSUPERUSER NOCREATEDB NOCREATEROLE BYPASSRLS;
GRANT CONNECT ON DATABASE ${POSTGRES_DB} TO uwh_backup;
GRANT USAGE ON SCHEMA public TO uwh_backup;
ALTER DEFAULT PRIVILEGES FOR ROLE ${POSTGRES_USER} IN SCHEMA public GRANT SELECT ON TABLES TO uwh_backup;
ALTER DEFAULT PRIVILEGES FOR ROLE ${POSTGRES_USER} IN SCHEMA public GRANT SELECT ON SEQUENCES TO uwh_backup;
SQL
