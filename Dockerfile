FROM php:8.3-apache

# Install required PHP extensions and enable mod_rewrite
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev \
    libjpeg-dev \
    libwebp-dev \
    libzip-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql mysqli mbstring zip exif fileinfo \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Configure Apache to listen on 0.0.0.0:10000 (Render default container port)
RUN sed -i 's/Listen 80/Listen 0.0.0.0:10000/' /etc/apache2/ports.conf \
    && sed -i 's/\*:80/*:10000/g' /etc/apache2/sites-available/000-default.conf

# Copy application source
COPY . /var/www/html/

# Forward runtime environment variables into PHP (Render injects these at container startup)
RUN printf '%s\n' \
    'PassEnv DG_APP_URL DG_SEED_DEMO_DATA DG_AVATAR_DIR' \
    'PassEnv DG_DB_HOST DG_DB_PORT DG_DB_USER DG_DB_PASS DG_DB_NAME DG_DATABASE_URL' \
    'PassEnv MYSQL_HOST MYSQL_PORT MYSQL_USER MYSQL_PASSWORD MYSQL_DATABASE MYSQL_URL DATABASE_URL' \
    > /etc/apache2/conf-available/pass-env.conf \
    && a2enconf pass-env

# Enable Apache security defaults, .htaccess overrides, and private-directory deny rules
COPY docker/apache/apache-override.conf /etc/apache2/conf-available/apache-override.conf
COPY docker/apache/apache-protect.conf /etc/apache2/conf-available/apache-protect.conf
RUN a2enconf security apache-override apache-protect

# Ensure avatar storage directory exists and is writable by Apache
RUN mkdir -p /var/www/html/storage/avatars \
    && chown -R www-data:www-data /var/www/html/storage

WORKDIR /var/www/html

EXPOSE 10000

# Start Apache in foreground (Render leaves Docker Command empty)
CMD ["apache2-foreground"]
