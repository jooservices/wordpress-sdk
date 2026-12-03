FROM php:8.5-cli-trixie

RUN apt-get update \
    && apt-get install --yes --no-install-recommends git make python3 unzip \
    && pecl install pcov \
    && docker-php-ext-enable pcov \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
