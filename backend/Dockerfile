# Image FPM : le CLI Symfony lance alors PHP-FPM (plusieurs processus, appels en parallèle)
# au lieu de php-cgi, qui traite un appel à la fois et redémarre toutes les 500 requêtes.
FROM php:8.3-fpm

# Install dependencies
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libpq-dev \
    libwebp-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    && docker-php-ext-configure gd --with-webp --with-jpeg --with-freetype \
    && docker-php-ext-install pdo pdo_pgsql gd
    

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Install Symfony CLI
RUN curl -sS https://get.symfony.com/cli/installer | bash \
    && mv /root/.config/symfony-cli/bin/symfony /usr/local/bin/symfony

# Set working directory
WORKDIR /app

# Expose port 9000 and start PHP-FPM server
EXPOSE 9000

# Set environment variables
ENV APP_ENV=dev
ENV APP_DEBUG=1
