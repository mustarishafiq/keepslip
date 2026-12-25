FROM php:8.3-cli-alpine
RUN apk add --no-cache libpq && apk add --no-cache --virtual .build postgresql-dev \
    && docker-php-ext-install -j"$(nproc)" pcntl pdo_pgsql opcache && apk del .build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction
COPY . .
RUN composer dump-autoload --no-dev --optimize && mkdir -p storage/app/private && chown -R www-data:www-data storage bootstrap/cache
USER www-data
