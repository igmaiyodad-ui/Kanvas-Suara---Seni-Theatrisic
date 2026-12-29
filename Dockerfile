FROM php:8.2-apache

# Aktifkan ekstensi PHP yang dibutuhkan dan mod_rewrite Apache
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

# Install dependency PHP (Composer)
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist || true

# Atur izin folder agar Apache bisa membaca dan menulis (storage/cache)
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Gunakan port 80
EXPOSE 80