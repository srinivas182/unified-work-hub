# Nightly database backup job (infra/kubernetes/base/backup.yaml): pg_dump,
# age encryption to HQ's public key, upload to object storage.
FROM postgres:17-alpine
RUN apk add --no-cache age aws-cli
USER postgres
