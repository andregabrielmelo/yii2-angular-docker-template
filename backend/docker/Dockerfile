# syntax=docker/dockerfile:1
# The API's PHP-FPM image. Build context: backend/.
#   base: PHP with the extensions the app needs
#   dev:  adds Composer and Xdebug, runs as the host user so files in the bind mount stay yours
#   vendor:  the code and its production dependencies
#   openapi: builds openapi/openapi.json from the code (swagger-php is a dev dependency)
#   prod: the code and its production dependencies baked in, opcache without timestamp checks,
#         run as www-data; also runs the migrations (app-migrate, deploy/compose.prod.yaml)

# 8.5 until Yii supports 8.6 (yiisoft/yii2 2.0.55 predates it); Dependabot ignores 8.6+.
# The version is written in the FROM line, where Dependabot can read and bump it.
FROM php:8.5-fpm-alpine AS base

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


FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# The dependencies first, in a layer of their own: it's rebuilt only when composer.lock changes.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist

COPY yii GlobalFunctions.php ./
# One line per folder: COPY with several sources copies their contents, not the folders.
COPY commands commands
COPY config config
COPY controllers controllers
COPY core core
COPY mail mail
COPY migrations migrations
COPY modules modules
# The API reference serves it at /api/docs/openapi.json.
COPY openapi openapi
COPY web web
# Every class is in the classmap: no filesystem lookups for classes at run time.
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction


# The API reference's description (/api/docs, ADR 020), built from the code this image ships, so
# the two always agree. Only the JSON leaves this stage: the dev dependencies never reach prod.
FROM base AS openapi

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist

COPY yii GlobalFunctions.php ./
COPY commands commands
COPY config config
COPY controllers controllers
COPY core core
COPY mail mail
COPY migrations migrations
COPY modules modules
COPY web web
# The config needs these settings to load. The export signs nothing and never connects to the
# database, and the placeholders exist only in this RUN.
RUN composer dump-autoload --no-interaction \
    && JWT_SECRET=openapi-build-stage-placeholder \
       DB_HOST=none DB_NAME=none DB_USER=none DB_PASSWORD=none \
       ./yii openapi/export


FROM base AS prod

ENV YII_ENV=prod \
    YII_DEBUG=0

# FPM runs as www-data from the start (no root master), so its pool sets no user.
RUN sed -i -e '/^user = /d' -e '/^group = /d' /usr/local/etc/php-fpm.d/www.conf \
    && cp "${PHP_INI_DIR}/php.ini-production" "${PHP_INI_DIR}/php.ini"
COPY docker/php/prod.ini "${PHP_INI_DIR}/conf.d/zz-app.ini"
COPY docker/migrate.sh /usr/local/bin/app-migrate

# Root owns the code, so the app can't change it; it writes only its runtime folders (the cache,
# the logs: compose.prod.yaml mounts a volume there, which starts with this folder's owner).
COPY --from=vendor /app /app
COPY --from=openapi /app/openapi/openapi.json /app/openapi/openapi.json
RUN mkdir -p runtime web/assets \
    && chown -R www-data:www-data runtime web/assets

USER www-data

CMD ["php-fpm"]
