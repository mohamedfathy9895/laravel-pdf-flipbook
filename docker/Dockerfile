ARG PHP=8.3
FROM php:${PHP}-cli
RUN apt-get update && apt-get install -y --no-install-recommends ghostscript poppler-utils git unzip libpq-dev \
    && docker-php-ext-install pdo_mysql pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
