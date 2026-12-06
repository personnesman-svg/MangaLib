# Backend image: Composer resolves exact package versions from composer.lock in a PHP 8.4 build stage.
# The runtime stage receives the complete Laravel application and its vendor directory.
# FIXED: ARCH-01 — Docker больше не генерирует случайный Laravel skeleton при каждой сборке; зависимости устанавливаются из composer.lock.
# AUDIT: INF-02 — extension installation checks loaded modules before compiling, but the complete image build still needs CI verification.
# AUDIT: INF-01 — current upload limits are intentionally preserved here; they will be restricted in the INF-01 phase.
FROM php:8.4-cli-alpine AS vendor

# Composer PHAR is copied from the official Composer image; PHP itself remains the project's exact 8.4 runtime.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Build only extensions that are not already enabled in this PHP image.
RUN set -eux; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev oniguruma-dev libxml2-dev curl-dev; \
    apk add --no-cache icu-libs libzip oniguruma libxml2 libcurl; \
    for ext in pdo_mysql mbstring intl zip bcmath opcache xml curl fileinfo exif; do \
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
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev oniguruma-dev libxml2-dev curl-dev; \
    apk add --no-cache icu-libs libzip oniguruma libxml2 libcurl; \
    for ext in pdo_mysql mbstring intl zip bcmath opcache xml curl fileinfo exif; do \
        if ! php -m | grep -i -x "$ext" >/dev/null 2>&1; then \
            docker-php-ext-install -j"$(nproc)" "$ext"; \
        fi; \
    done; \
    apk del .build-deps; \
    printf '%s\n' \
        'upload_max_filesize=16M' \
        'post_max_size=512M' \
        'max_file_uploads=501' \
        'max_execution_time=300' \
        'memory_limit=512M' \
        > /usr/local/etc/php/conf.d/manga.ini; \
    printf '%s\n' '[www]' 'request_terminate_timeout=300' > /usr/local/etc/php-fpm.d/zz-manga.conf

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html/

RUN mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000
CMD ["php-fpm", "-F"]
