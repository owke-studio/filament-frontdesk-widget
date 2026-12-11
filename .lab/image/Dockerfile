# Each tool is its own FROM stage, because Dependabot proposes new digests for FROM lines only.
FROM docker.io/library/composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f AS composer
FROM docker.io/library/node:24-trixie-slim@sha256:dba4ec110a0d6a2f5c030319586a231e634325e344b80577e25f9cbf303aa6f7 AS node

# PHP 8.4, as ark runs: a new minor is a hand edit here and in composer.json.
FROM docker.io/library/php:8.4-cli-trixie@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01

RUN --mount=type=cache,target=/var/cache/apt,sharing=locked \
    --mount=type=cache,target=/var/lib/apt/lists,sharing=locked \
    apt-get update && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev

RUN docker-php-ext-install -j"$(nproc)" intl zip \
 && printf 'memory_limit=1G\n' >/usr/local/etc/php/conf.d/project.ini

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
 && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Lets git and Composer run in a checkout a Mac or CI mounts as another owner, or as root.
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN git config --system --add safe.directory '*'
