# syntax=docker/dockerfile:1
# The API's PHP-FPM image. Build context: backend/.
#   base: PHP with the extensions the app needs
#   dev:  adds Composer and Xdebug, runs as the host user so files in the bind mount stay yours
# The production target arrives with the deploy phase (PLAN.md, phase 7).

# 8.5 until Yii supports 8.6 (yiisoft/yii2 2.0.55 predates it).
ARG PHP_VERSION=8.5

FROM php:${PHP_VERSION}-fpm-alpine AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl opcache pdo_pgsql

# Workers see the container's environment (DB_*, MAILER_DSN, ...): FPM clears it by default.
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf

WORKDIR /app


FROM base AS dev

ARG UID=1000
ARG GID=1000

# www-data takes the host user's ids, and FPM runs as it (no root master), so composer, yii and
# the app write files the host user owns.
RUN apk add --no-cache shadow \
    && groupmod --non-unique --gid "${GID}" www-data \
    && usermod --non-unique --uid "${UID}" --gid "${GID}" www-data \
    && apk del shadow \
    && sed -i -e '/^user = /d' -e '/^group = /d' /usr/local/etc/php-fpm.d/www.conf \
    && install-php-extensions xdebug \
    && cp "${PHP_INI_DIR}/php.ini-development" "${PHP_INI_DIR}/php.ini" \
    && mkdir -p /tmp/composer/cache \
    && chown -R www-data:www-data /tmp/composer

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/dev.ini "${PHP_INI_DIR}/conf.d/zz-app.ini"
COPY docker/entrypoint-dev.sh /usr/local/bin/app-entrypoint

ENV COMPOSER_HOME=/tmp/composer \
    XDEBUG_MODE=off

USER www-data

ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]
