FROM composer:2 AS composer
FROM php:8.3-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-install pdo_mysql
# Dépôt de médias : images 15 Mo et vidéos 500 Mo (app.media_max_bytes,
# app.video_max_bytes), avec une marge pour l'enveloppe multipart.
RUN { \
        echo 'upload_max_filesize=500M'; \
        echo 'post_max_size=520M'; \
        echo 'max_execution_time=300'; \
    } > /usr/local/etc/php/conf.d/depot-medias.ini
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app

CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]
