# PHP 8.2 Alpine for development and tests
FROM php:8.2-cli-alpine

RUN apk add --no-cache \
    git \
    unzip \
    bash \
    libzip-dev \
    libpq \
    libpng \
    libjpeg-turbo \
    libwebp \
    freetype \
    nodejs \
    npm

# pdo_mysql / pdo_pgsql: Database suite on the MySQL, MariaDB and PostgreSQL services (make test-with-db, REQ-TEST-005)
RUN apk add --no-cache --virtual .pg-build postgresql-dev \
    && docker-php-ext-install -j2 zip pdo_mysql pdo_pgsql \
    && apk del .pg-build

# gd: StorageKit (require-dev, content store adapter tests)
RUN apk add --no-cache --virtual .gd-build libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j2 gd \
    && apk del .gd-build

# pnpm for the TypeScript assets (REQ-ASSETS-001)
RUN npm install -g pnpm@9.15.0

# PCOV for code coverage
RUN apk add --no-cache $PHPIZE_DEPS \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN git config --global --add safe.directory /app

WORKDIR /app

ENV COMPOSER_ALLOW_SUPERUSER=1
ENV PATH="/app/vendor/bin:${PATH}"
