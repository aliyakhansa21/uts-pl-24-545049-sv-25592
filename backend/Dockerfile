# Tahap 1: Base runtime (FrankenPHP v1.14.2 / PHP 8.3.38 Alpine, dikunci digest)
FROM dunglas/frankenphp:php8.3-alpine@sha256:1cb7a8e93cde46994db23661eb346035e6c90be45d4718c50e031299b601a1eb AS base

RUN install-php-extensions \
    pdo_mysql \
    gd \
    intl \
    zip \
    opcache

WORKDIR /app

# Tahap 2: Build dependensi Composer (tidak ikut ke image runtime akhir)
FROM base AS builder

COPY --from=composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --optimize

# Tahap 3: Runtime minimal & non-root
FROM base AS runtime

ENV SERVER_NAME=":8000" \
    XDG_DATA_HOME="/data" \
    XDG_CONFIG_HOME="/config"

RUN apk upgrade --no-cache \
    && addgroup -g 10001 -S appgroup \
    && adduser -u 10001 -S -D -G appgroup appuser

COPY --chown=appuser:appgroup --from=builder /app /app

RUN mkdir -p /app/storage/logs \
            /app/storage/framework/cache/data \
            /app/storage/framework/sessions \
            /app/storage/framework/views \
            /app/storage/app/public \
            /app/bootstrap/cache \
            /data/caddy \
            /config/caddy \
    && chown -R appuser:appgroup /app/storage /app/bootstrap/cache /data /config

EXPOSE 8000
USER appuser