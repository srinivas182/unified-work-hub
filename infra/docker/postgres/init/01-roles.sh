#!/bin/sh
# Creates the two database roles used by the platform (see docs/architecture/tenancy-and-isolation.md):
#   uwh_owner  - owns the schema and runs migrations (created by the image)
#   uwh_app    - used by the running application; cannot bypass row-level security
set -eu
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<SQL
CREATE ROLE uwh_app LOGIN PASSWORD '${UWH_APP_PASSWORD}' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
GRANT CONNECT ON DATABASE ${POSTGRES_DB} TO uwh_app;
GRANT USAGE ON SCHEMA public TO uwh_app;
ALTER DEFAULT PRIVILEGES FOR ROLE ${POSTGRES_USER} IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO uwh_app;
ALTER DEFAULT PRIVILEGES FOR ROLE ${POSTGRES_USER} IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO uwh_app;
SQL
