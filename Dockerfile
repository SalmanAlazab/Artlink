# ============================================================================
# Artlink — Production Dockerfile for Render.com (Docker Web Service)
# Runtime: PHP 8.3 + Apache 2.4 (DocumentRoot -> /var/www/html/public)
# ============================================================================

FROM php:8.3-apache

# 1. Install system dependencies and required Laravel PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
        ca-certificates \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        zip \
        opcache \
    # ------------------------------------------------------------------------
    # Optional SQL Server (sqlsrv / pdo_sqlsrv) support on Debian Bookworm:
    # Uncomment the block below if connecting directly to Microsoft SQL Server
    # from Render (requires Microsoft ODBC Driver 18 + unixodbc-dev):
    #
    # && apt-get install -y --no-install-recommends gnupg2 curl unixodbc-dev \
    # && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc \
    #      | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
    # && echo "deb [arch=amd64 signed-by=/usr/share/keyrings/microsoft-prod.gpg] https://packages.microsoft.com/debian/12/prod bookworm main" \
    #      > /etc/apt/sources.list.d/mssql-release.list \
    # && apt-get update \
    # && ACCEPT_EULA=Y apt-get install -y --no-install-recommends msodbcsql18 \
    # && pecl install sqlsrv pdo_sqlsrv \
    # && docker-php-ext-enable sqlsrv pdo_sqlsrv \
    # ------------------------------------------------------------------------
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# 2. Production PHP & OPcache hardening (rely strictly on runtime env vars)
RUN { \
        echo "expose_php = Off"; \
        echo "display_errors = Off"; \
        echo "log_errors = On"; \
        echo "error_log = /dev/stderr"; \
        echo "memory_limit = 256M"; \
        echo "upload_max_filesize = 8M"; \
        echo "post_max_size = 10M"; \
        echo "opcache.enable = 1"; \
        echo "opcache.memory_consumption = 128"; \
        echo "opcache.interned_strings_buffer = 16"; \
        echo "opcache.max_accelerated_files = 10000"; \
        echo "opcache.validate_timestamps = 0"; \
    } > /usr/local/etc/php/conf.d/99-artlink-production.ini

# 3. Configure Apache DocumentRoot -> /var/www/html/public with AllowOverride All & mod_rewrite
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN a2enmod rewrite headers \
    && sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && { \
        echo "<Directory ${APACHE_DOCUMENT_ROOT}>"; \
        echo "    Options -Indexes -MultiViews +FollowSymLinks"; \
        echo "    AllowOverride All"; \
        echo "    Require all granted"; \
        echo "</Directory>"; \
        echo "ServerTokens Prod"; \
        echo "ServerSignature Off"; \
    } > /etc/apache2/conf-available/artlink.conf \
    && a2enconf artlink

# 4. Install Composer 2 binary
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# 5. Copy application source (.dockerignore excludes .env, vendor, node_modules, .git)
COPY . /var/www/html

# 6. Install production PHP dependencies (no dev packages, optimized PSR-4 classmap)
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-dev --optimize-autoloader --no-interaction

# 7. Ensure runtime storage & cache directories exist with proper www-data ownership
RUN mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        public/uploads/artworks \
    && chown -R www-data:www-data storage bootstrap/cache public/uploads \
    && chmod -R 775 storage bootstrap/cache public/uploads

EXPOSE 80

CMD ["apache2-foreground"]
