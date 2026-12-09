# syntax=docker/dockerfile:1.7

# A patch-level tag, not php:8.5-fpm. The floating tag moves without a commit, so
# "which PHP shipped" stops being answerable from the repository: the pentest measured
# an image built from a tag that had already been replaced (PW-18). 8.5.13 is the
# newest 8.5 published when this was pinned.
ARG PHP_VERSION=8.5.13

FROM php:${PHP_VERSION}-fpm AS base

ARG UID=1000
ARG GID=1000

LABEL org.opencontainers.image.title="vakproef" \
      org.opencontainers.image.description="Vakproef - medical training and certification platform" \
      org.opencontainers.image.source="https://github.com/mjmeijerman/project-x"

# PW-18, second half. The base tag is a snapshot of Debian trixie, and Debian keeps
# publishing security updates for that point release after the snapshot. The RUN below
# upgrades to them. With `cache-from` pointing at the layer cache (CI: scope dev and prod)
# that RUN is a cache hit and never re-runs, so the fixable-CVE gate goes red on every
# pull request while a fix is already published: run 48390343280, CVE-2026-136270
# libc-bin 2.41-12+deb13u5 -> 2.41-12+deb13u6, measured by scripts/image-cve-gate.sh,
# which is the gate this exists to clear.
#
# The argument is the cache key: its value is part of the RUN's command text, so a new
# value rebuilds the Debian refresh (and every layer after it) and nothing before it.
# .github/workflows/ci.yml overrides it with the ISO week, which is what makes the apt
# layers refresh weekly instead of never. The default is a fixed string, so a plain
# `docker build` and a laptop `make image` stay on the cache; nothing is installed here
# just to force a miss.
ARG DEBIAN_REFRESH=default

RUN echo "debian package refresh: ${DEBIAN_REFRESH}" \
    && apt-get update \
    # PW-18: the tag is a snapshot of Debian trixie, and Debian keeps publishing
    # security updates for that point release after it. Without this line the image
    # ships whatever the tag froze (openssl 3.5.9 with two fixable HIGH advisories,
    # libzstd1 with one), and a rebuild picks up nothing. Measured by
    # scripts/image-cve-gate.sh, which is what CI runs.
    && apt-get upgrade -y --no-install-recommends \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libzip-dev \
        libonig-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libwebp-dev \
    # mbstring and opcache are compiled into php:8.5-fpm already.
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install \
        pdo_mysql \
        intl \
        zip \
        bcmath \
        pcntl \
        gd \
    && pecl install redis \
    && docker-php-ext-enable redis \
    # Purge the -dev headers but keep the runtime libraries they pulled in.
    && apt-get purge -y libicu-dev libzip-dev libonig-dev libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/pear \
    # The checkout is read-only to us and its owner is whatever the CI runner
    # happens to be (uid 1000 locally, 1001 on GitHub, root on Bitbucket), so
    # git must not refuse to inspect the repository it did not create.
    && git config --system --add safe.directory /var/www/html

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN groupadd --gid "${GID}" app \
    && useradd --uid "${UID}" --gid app --create-home --shell /bin/bash app

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# dev: xdebug, sources are bind-mounted, entrypoint prepares the app
# ---------------------------------------------------------------------------
FROM base AS dev

USER root

# Node comes from the official image so that "npm" works inside the app
# container; the project never installs Node on the host.
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && node --version \
    && npm --version

RUN pecl install xdebug pcov \
    && docker-php-ext-enable xdebug pcov \
    && rm -rf /tmp/pear

COPY docker/xdebug.ini /usr/local/etc/php/conf.d/zz-xdebug.ini
# pcov is the coverage driver and it is off until a command turns it on: xdebug stays
# for step debugging, and measuring a run with it was the slowest step of the gate.
COPY docker/pcov.ini /usr/local/etc/php/conf.d/zz-pcov.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

# The directories the container writes to are named volumes (see compose.yml),
# and Docker seeds an empty volume from the image, ownership included. Creating
# them here as "app" is what makes the volumes writable without touching the
# ownership of the checkout itself.
RUN mkdir -p \
        vendor \
        node_modules \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        public/build \
        /tmp/phpstan \
    && chown -R app:app vendor node_modules storage bootstrap/cache public/build /tmp/phpstan

ENV APP_ENV=local

USER app

ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# assets: node build of the frontend, shared with the prod stage
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /build

COPY package.json package-lock.json ./
# A BuildKit cache mount and not a layer: the npm download cache survives every
# rebuild of this stage, including the ones where package-lock.json changed and the
# layer cache cannot help. It is never written into the image.
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund

COPY vite.config.js ./
COPY resources ./resources
COPY public ./public

RUN npm run build

# ---------------------------------------------------------------------------
# prod: no dev dependencies, no node, no xdebug
# ---------------------------------------------------------------------------
FROM base AS prod

ENV APP_ENV=production \
    APP_DEBUG=false

# PW-18: the shipped image compiles nothing, so it needs no C toolchain and no kernel
# headers. They arrive anyway - linux-libc-dev comes with libc6-dev, which the base
# needs to build the PHP extensions - and linux-libc-dev alone carried three CRITICAL
# advisories with no fixed version (a CVE in the kernel headers is not something this
# image can act on). Purging it takes libc6-dev and gcc with it: the whole toolchain,
# in the prod target only, because the dev target still installs xdebug and pcov with
# pecl. `make smoke` boots the result, so a runtime library removed by mistake fails
# there rather than on a customer's server.
RUN apt-get update \
    && apt-get purge -y linux-libc-dev \
    # No autoremove: libicu, libzip and libpng were installed as build dependencies in
    # the base stage, so they are marked "auto" and autoremove would take the runtime
    # libraries intl and zip link against with it - which surfaces as a composer run
    # in this stage refusing ext-intl, not as anything a reader would recognise.
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --chown=app:app composer.json composer.lock ./

# Dependencies alone first: this layer is only rebuilt when composer files change.
# The cache mount is what keeps a changed composer.lock from re-downloading every
# package: it holds Composer's download cache (~/.composer) and never vendor/. The
# npm mirror of this is in the assets stage (~/.npm).
RUN --mount=type=cache,target=/root/.composer,sharing=locked \
    composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --optimize-autoloader --no-scripts

COPY --chown=app:app . .
COPY --from=assets --chown=app:app /build/public/build ./public/build

# Now that artisan exists, the post-autoload scripts can run. `package:discover` boots the
# configuration, and config/instance.php needs an instance name; this build-time name is not
# a customer - the image is every instance's, and identity arrives from the environment at
# boot (the filament step below says the same thing for the same reason).
RUN --mount=type=cache,target=/root/.composer,sharing=locked \
    TENANT=build composer dump-autoload --no-dev --optimize --no-interaction

COPY docker/php-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint

RUN chmod +x /usr/local/bin/entrypoint \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R app:app storage bootstrap/cache public

# Filament's CSS, JS and fonts belong to the image, so they are published here, by
# the user that will run them. They used to be published from a composer
# post-autoload-dump script, and composer also runs against a checkout the container
# does not own (uid 1001 on a GitHub runner): the mkdir into public/ then failed with
# "Permission denied" in CI while passing on a laptop, where the container user is
# the checkout's owner. Nothing writes the sources at runtime; the panel's assets are
# baked in, like public/build.
USER app

# The panel's assets are published at build time, and that boots the configuration, which
# needs an instance name (config/instance.php). The name here is a build-time one on
# purpose: the image is every instance's, so identity arrives from the environment at
# boot and never from a layer.
RUN TENANT=build php artisan filament:upgrade

ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
