FROM php:8.3-apache

# Install required extensions
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libwebp-dev \
    libzip-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql mysqli mbstring zip exif fileinfo \
    && a2enmod rewrite

# Set Apache to listen on 0.0.0.0:10000
RUN sed -i 's/Listen 80/Listen 0.0.0.0:10000/' /etc/apache2/ports.conf
# Update the default virtual host to use the new port
RUN sed -i 's/:\*80/:*10000/g' /etc/apache2/sites-available/000-default.conf

# Copy application source
COPY . /var/www/html/

# Ensure .htaccess files are respected
RUN a2enconf "security"
# Enable overrides for the application root
COPY apache-override.conf /etc/apache2/conf-available/apache-override.conf
RUN a2enconf apache-override.conf
RUN a2enconf "security"

# Set working directory
WORKDIR /var/www/html

# Expose the port (optional for documentation)
EXPOSE 10000

# Start Apache in foreground (Render leaves Docker command empty)
CMD ["apache2-foreground"]

# … existing Dockerfile lines …

# Enable the custom protection file (adds the <Directory …> blocks)
COPY apache-protect.conf /etc/apache2/conf-available/apache-protect.conf
RUN a2enconf apache-protect.conf