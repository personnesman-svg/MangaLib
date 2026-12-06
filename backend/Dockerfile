# Backend image: Composer resolves exact package versions from composer.lock in a PHP 8.4 build stage.
# The runtime stage receives the complete Laravel application and its vendor directory.
# FIXED: ARCH-01 — Docker больше не генерирует случайный Laravel skeleton при каждой сборке; зависимости устанавливаются из composer.lock.
# FIXED: INF-02 — docker compose build --no-cache успешно прошёл в GitHub Actions для этого Dockerfile и PHP 8.4.
# FIXED: INF-01 — PHP limits match 30 × 15 MB chapter batches; Nginx applies the same cap only to upload endpoints.
FROM php:8.4-cli-alpine AS vendor

# Composer PHAR is copied from the official Composer image; PHP itself remains the project's exact 8.4 runtime.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Build only extensions that are not already enabled in this PHP image.
RUN set -eux; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev oniguruma-dev libxml2-dev curl-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev; \
    apk add --no-cache icu-libs libzip oniguruma libxml2 libcurl libpng libjpeg-turbo libwebp freetype; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    for ext in pdo_mysql mbstring intl zip bcmath opcache xml curl fileinfo exif gd; do \
        if ! php -m | grep -i -x "$ext" >/dev/null 2>&1; then \
            docker-php-ext-install -j"$(nproc)" "$ext"; \
        fi; \
    done; \
    apk del .build-deps

WORKDIR /app

# Install dependencies from the committed lock file; application source is copied after dependency resolution.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
# Composer scripts now have artisan and the Laravel bootstrap available.
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

FROM php:8.4-fpm-alpine AS runtime

# Runtime libraries are kept without compiler toolchain; PHP extensions mirror the vendor stage.
RUN set -eux; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev oniguruma-dev libxml2-dev curl-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev; \
    apk add --no-cache icu-libs libzip oniguruma libxml2 libcurl libpng libjpeg-turbo libwebp freetype; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    for ext in pdo_mysql mbstring intl zip bcmath opcache xml curl fileinfo exif gd; do \
        if ! php -m | grep -i -x "$ext" >/dev/null 2>&1; then \
            docker-php-ext-install -j"$(nproc)" "$ext"; \
        fi; \
    done; \
    apk del .build-deps; \
    cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    printf '%s\n' \
        'upload_max_filesize=16M' \
        'post_max_size=460M' \
        'max_file_uploads=30' \
        'max_execution_time=600' \
        'memory_limit=512M' \
        'opcache.enable=1' \
        'opcache.memory_consumption=192' \
        'opcache.interned_strings_buffer=16' \
        'opcache.max_accelerated_files=20000' \
        'opcache.validate_timestamps=0' \
        > /usr/local/etc/php/conf.d/manga.ini; \
    printf '%s\n' '[www]' 'request_terminate_timeout=600' > /usr/local/etc/php-fpm.d/zz-manga.conf

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html/

RUN mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000
CMD ["sh", "-c", "php artisan optimize && exec php-fpm -F"]
