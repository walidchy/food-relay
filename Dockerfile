FROM node:22-alpine AS assets
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

FROM composer:2 AS composer-binary

FROM php:8.4-cli-alpine
RUN apk add --no-cache libpq oniguruma && \
    apk add --no-cache --virtual .php-build postgresql-dev oniguruma-dev $PHPIZE_DEPS && \
    docker-php-ext-install pdo_pgsql mbstring && \
    apk del .php-build
COPY --from=composer-binary /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY . .
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader && \
    chown -R www-data:www-data storage bootstrap/cache
COPY --from=assets /app/public/build ./public/build
USER www-data
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
