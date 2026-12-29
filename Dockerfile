FROM php:8.3-cli-alpine

# Build tooling + SQLite headers to compile pdo_sqlite, plus pcov for test coverage.
RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS sqlite-dev \
    && docker-php-ext-install pdo_sqlite \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del .build-deps

# Composer (copied from the official image).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
