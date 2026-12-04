FROM composer:2 AS composer
FROM php:8.3-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-install pdo_mysql
# Dépôt de médias : 15 Mo par fichier (app.media_max_bytes), marge pour l'enveloppe multipart.
RUN { \
        echo 'upload_max_filesize=15M'; \
        echo 'post_max_size=20M'; \
    } > /usr/local/etc/php/conf.d/depot-medias.ini
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app

CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]
