FROM php:8.2-apache

# Install ekstensi PHP yang dibutuhkan
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libzip-dev \
    && docker-php-ext-install mysqli pdo pdo_mysql zip \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Salin semua file proyek
COPY . /var/www/html/

# Install dependency PHP
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist || true

# Atur izin folder
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Pastikan Apache mendengarkan port dari $PORT (default 80)
CMD bash -c "PORT=\${PORT:-80}; sed -i \"s/80/\${PORT}/g\" /etc/apache2/sites-available/000-default.conf /etc/apache2/ports.conf && apache2-foreground"