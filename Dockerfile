# Stage 1: Install PHP Composer dependencies
FROM composer:2 AS composer-deps
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --prefer-dist \
    --ignore-platform-reqs

# Stage 2: Build Frontend Client & Inertia SSR Bundles
FROM node:22-alpine AS frontend-builder
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
COPY --from=composer-deps /app/vendor ./vendor
RUN npm run build:ssr

# Stage 3: Inertia SSR Runtime Container (target: ssr)
FROM node:22-alpine AS ssr
WORKDIR /app
ENV NODE_ENV=production
COPY --from=frontend-builder /app/bootstrap/ssr ./bootstrap/ssr
COPY --from=frontend-builder /app/node_modules ./node_modules
COPY package.json ./
EXPOSE 13714
CMD ["node", "bootstrap/ssr/app.js"]

# Stage 4: Laravel PHP-FPM + Nginx Production Container (target: app)
FROM serversideup/php:8.4-fpm-nginx AS app
USER root
RUN install-php-extensions bcmath exif gd intl pcntl pdo_pgsql redis zip
USER www-data

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --from=composer-deps --chown=www-data:www-data /app/vendor ./vendor
COPY --from=frontend-builder --chown=www-data:www-data /app/public/build ./public/build
COPY --from=frontend-builder --chown=www-data:www-data /app/bootstrap/ssr ./bootstrap/ssr

RUN php artisan package:discover --ansi \
    && php artisan filament:assets --ansi || true

ENV PHP_OPCACHE_ENABLE=1
ENV AUTORUN_ENABLED=false
ENV SSL_MODE=off
