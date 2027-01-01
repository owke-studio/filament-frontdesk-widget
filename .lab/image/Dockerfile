# Each tool is its own FROM stage, because Dependabot proposes new digests for FROM lines only.
FROM docker.io/library/composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer

# PHP 8.4, as ark runs: a new minor is a hand edit here and in composer.json.
FROM docker.io/library/php:8.4-cli-trixie@sha256:97629426f6d3c1ba775118d436d47081b91b2be1e78f5d2beddf379c845ab990

RUN --mount=type=cache,target=/var/cache/apt,sharing=locked \
    --mount=type=cache,target=/var/lib/apt/lists,sharing=locked \
    apt-get update && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev

RUN docker-php-ext-install -j"$(nproc)" intl zip \
 && printf 'memory_limit=1G\n' >/usr/local/etc/php/conf.d/project.ini

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

# Lets git and Composer run in a checkout a Mac or CI mounts as another owner, or as root.
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN git config --system --add safe.directory '*'
