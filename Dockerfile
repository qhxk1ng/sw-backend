FROM php:8.3.14-fpm

WORKDIR /var/www

RUN apt-get update && apt-get install -y \
    nginx \
    build-essential \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    locales \
    zip \
    unzip \
    git \
    curl \
    libonig-dev \
    libzip-dev \
    libxml2-dev \
    libgd-dev \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --enable-gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring zip exif pcntl bcmath gd

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

COPY composer.lock composer.json patch-vendor.php /var/www/
RUN composer install --no-interaction --prefer-dist --no-scripts --no-dev \
    && php /var/www/patch-vendor.php \
    && rm -f /var/www/patch-vendor.php

COPY . /var/www
COPY nginx/conf.d/app.conf /etc/nginx/sites-enabled/default
COPY php/local.ini /usr/local/etc/php/conf.d/local.ini
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh \
    && mkdir -p storage/app/public storage/app/avatars storage/app/content storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache \
    && rm -f /etc/nginx/sites-enabled/default.bak

EXPOSE 80
CMD ["/usr/local/bin/docker-entrypoint.sh"]
