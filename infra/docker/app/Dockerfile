# syntax=docker/dockerfile:1.7
#
# One image per release: the Laravel API on FrankenPHP plus the built web app,
# served from the same address (ADR-0014: same-origin cookies). The deployment
# role (cell or control plane, ADR-0015) and process (web, worker, scheduler,
# migrations) are chosen at run time. Build from the repository root:
#
#   docker build -f infra/docker/app/Dockerfile -t uwh-app .

ARG PHP_VERSION=8.3

# ---- Web app (static files) ---------------------------------------------------
FROM node:22-alpine AS web
WORKDIR /repo
RUN corepack enable
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml turbo.json tsconfig.base.json .npmrc ./
COPY packages ./packages
COPY apps/web ./apps/web
COPY apps/edge/package.json ./apps/edge/package.json
COPY apps/mobile/package.json ./apps/mobile/package.json
RUN pnpm install --frozen-lockfile --filter "@uwh/web..." \
 && pnpm --filter "@uwh/web..." run build

# ---- PHP dependencies ----------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY apps/api/composer.json apps/api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY apps/api ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-scripts

# ---- Runtime --------------------------------------------------------------------
FROM dunglas/frankenphp:1-php${PHP_VERSION}-alpine AS app

RUN install-php-extensions pdo_pgsql redis gd intl bcmath pcntl opcache zip \
 && adduser -D -H -u 10001 app \
 && setcap -r /usr/local/bin/frankenphp \
 && mkdir -p /data/caddy /config/caddy \
 && chown -R app:app /data/caddy /config/caddy

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    SERVER_NAME=:8080 \
    PHP_INI_SCAN_DIR=":/usr/local/etc/php/app.d"

COPY infra/docker/app/php.ini /usr/local/etc/php/app.d/app.ini
COPY infra/docker/app/Caddyfile /etc/caddy/Caddyfile

WORKDIR /app
COPY --from=vendor --chown=app:app /app /app
COPY --from=web --chown=app:app /repo/apps/web/dist /app/spa

# Package discovery needs the app, not the network.
RUN php artisan package:discover --ansi \
 && chown -R app:app /app/bootstrap/cache /app/storage

USER app
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s CMD wget -qO- http://127.0.0.1:8080/api/v1/health >/dev/null || exit 1

# Web by default. Kubernetes overrides the command for the queue worker
# (php artisan queue:work), the scheduler (php artisan schedule:work) and
# migrations (php artisan migrate --force --database=pgsql_owner).
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
