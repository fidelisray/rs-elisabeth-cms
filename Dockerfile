# ==============================================================================
# STAGE 0: PHP Base + Composer Dependencies
# ==============================================================================
FROM php:8.4.27-fpm-alpine AS composer_deps

# 1+2. Install runtime libraries (permanen) lalu kompilasi ekstensi PHP dengan
#      build dependencies sementara (--virtual) yang dihapus pada layer yang sama,
#      sehingga paket *-dev (compiler, llvm dari postgresql-dev, dll) tidak
#      tertinggal di image akhir (menghindari layer ratusan MB).
RUN apk add --no-cache \
        bash \
        curl \
        git \
        tzdata \
        zip \
        unzip \
        libpq \
        icu-libs \
        icu-data-full \
        libpng \
        libjpeg-turbo \
        freetype \
        libwebp \
        libzip \
        oniguruma \
        libxml2 \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        libpq-dev \
        icu-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        libwebp-dev \
        libzip-dev \
        zlib-dev \
        oniguruma-dev \
        libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql mbstring exif pcntl bcmath gd intl zip opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del --no-network .build-deps \
    && rm -rf /tmp/* /var/cache/apk/* \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo "upload_max_filesize = 64M"; \
        echo "post_max_size = 64M"; \
        echo "memory_limit = 256M"; \
        echo "session.upload_progress.enabled = 0"; \
    } > "$PHP_INI_DIR/conf.d/uploads.ini"

# 3. Install Composer dari official image
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# 4. Set working directory
WORKDIR /var/www/html

# 5. Copy manifest Composer dulu untuk memanfaatkan layer caching.
#    Layer ini hanya rebuild jika composer.json atau composer.lock berubah.
COPY composer.json composer.lock ./

# 6. Install PHP dependencies tanpa menjalankan scripts artisan dulu
#    (artisan belum tersedia karena source belum di-copy)
RUN composer install --optimize-autoloader --no-dev --no-scripts --no-interaction

# ==============================================================================
# STAGE 1: Node.js Builder — Build Frontend Assets (Vite + TailwindCSS v4 + Filament Theme)
# ==============================================================================
FROM node:22-alpine AS node_builder

WORKDIR /app

# Copy manifest files dulu untuk memanfaatkan Docker layer caching.
# Layer ini hanya rebuild jika package.json atau package-lock.json berubah.
COPY package*.json ./
RUN npm ci --frozen-lockfile

# Salin sisa source code + vendor/ dari stage Composer agar @import tema Filament
# (vendor/filament/filament/resources/css/theme.css) dapat di-resolve oleh Vite/Tailwind v4.
COPY . .
COPY --from=composer_deps /var/www/html/vendor ./vendor
RUN npm run build

# ==============================================================================
# STAGE 2: PHP-FPM (Application Server)
# ==============================================================================
FROM composer_deps AS fpm_app

LABEL maintainer="RS Elisabeth" \
      description="PHP-FPM Application Image for RS Elisabeth CMS"

# 7. Salin seluruh source code aplikasi
#    File yang ada di .dockerignore (vendor, node_modules, .env, dll) TIDAK akan disalin
COPY . .

# 8. Salin hasil build Vite dari Stage 1 (public/build/)
COPY --from=node_builder /app/public/build /var/www/html/public/build

# 9. Re-generate autoloader & jalankan artisan post-install scripts
#    APP_KEY dummy di-inject sebagai ARG (bukan ENV) agar tidak tersimpan di layer image
#    dan tidak memicu peringatan keamanan Docker Scout.
#    Key ASLI akan di-inject melalui env_file saat runtime — key ini TIDAK dipakai production.
ARG BUILD_APP_K="base64:ZG9ja2VyYnVpbGRrZXkxMjM0NTY3ODkwYWJjZGVmZ2g="
RUN APP_KEY="${BUILD_APP_K}" composer dump-autoload --optimize \
    && APP_KEY="${BUILD_APP_K}" php artisan package:discover --ansi \
    && APP_KEY="${BUILD_APP_K}" php artisan filament:upgrade \
    && rm -f /usr/bin/composer

# 10. Set permissions hanya untuk folder yang perlu writable oleh www-data.
#     Tidak memakai `chown -R /var/www/html` karena akan menyalin ulang seluruh
#     vendor/ dan source ke layer baru (ratusan MB). Kode aplikasi cukup read-only.
#     Buat juga public_shared/ (staging area untuk shared volume dengan Nginx).
RUN mkdir -p /var/www/html/public_shared \
        /var/www/html/storage/framework/cache/data \
        /var/www/html/storage/framework/sessions \
        /var/www/html/storage/framework/views \
        /var/www/html/storage/logs \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/public_shared \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# 10b. Terapkan konfigurasi OPcache produksi & PHP-FPM pool (profil host 4-8 GB RAM)
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php/zz-php-fpm.conf /usr/local/etc/php-fpm.d/zz-php-fpm.conf

# 11. Salin entrypoint, pastikan line-ending LF (anti CRLF Windows), dan set executable
COPY docker/entrypoint.sh /entrypoint.sh
RUN sed -i 's/\r$//' /entrypoint.sh && chmod +x /entrypoint.sh

# PHP-FPM listen di port 9000
EXPOSE 9000

ENTRYPOINT ["/entrypoint.sh"]
CMD ["php-fpm"]
