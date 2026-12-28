ARG PHP=8.3
FROM php:${PHP}-cli
RUN apt-get update && apt-get install -y --no-install-recommends ghostscript poppler-utils nodejs git unzip libpq-dev libjpeg-dev libpng-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install gd pdo_mysql pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
