# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# PHP 8.5 depuis les paquets Alpine : extensions précompilées, donc une image
# construite en quelques minutes même sur une petite machine.
# ---------------------------------------------------------------------------
FROM alpine:3.25 AS base

RUN apk add --no-cache \
        icu-data-full \
        php85 \
        php85-bcmath \
        php85-ctype \
        php85-curl \
        php85-dom \
        php85-exif \
        php85-fileinfo \
        php85-fpm \
        php85-gd \
        php85-iconv \
        php85-intl \
        php85-mbstring \
        php85-openssl \
        php85-pcntl \
        php85-pdo_mysql \
        php85-pdo_sqlite \
        php85-pecl-redis \
        php85-phar \
        php85-posix \
        php85-session \
        php85-simplexml \
        php85-sodium \
        php85-tokenizer \
        php85-xml \
        php85-xmlreader \
        php85-xmlwriter \
        php85-zip \
        unzip \
    && ln -sf /usr/bin/php85 /usr/bin/php \
    && ln -sf /usr/sbin/php-fpm85 /usr/sbin/php-fpm \
    && adduser -D -u 1000 www

COPY docker/php/fpm.conf /etc/php85/php-fpm.conf
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
RUN chown www:www /var/www/html

# Rien ne s'exécute en root : ni PHP, ni Composer, ni Artisan.
USER www

EXPOSE 9000
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Développement : le code est monté depuis la machine hôte, seul vendor/ est
# préparé dans l'image.
# ---------------------------------------------------------------------------
FROM base AS dev

COPY docker/php/dev.ini /etc/php85/conf.d/zz-worknest.ini
COPY --chown=www:www composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader
COPY --chown=www:www . .
RUN composer dump-autoload --optimize --no-scripts

# ---------------------------------------------------------------------------
# Production : tout est dans l'image, rien n'est monté depuis la machine hôte.
# ---------------------------------------------------------------------------
FROM node:26-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

FROM base AS prod

COPY docker/php/prod.ini /etc/php85/conf.d/zz-worknest.ini
COPY --chown=www:www composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader
COPY --chown=www:www . .
COPY --from=assets --chown=www:www /app/public/build ./public/build
RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && mkdir -p storage/app/demo storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && cp -r database/seeders/images/spaces storage/app/public/ \
    && php artisan package:discover \
    && php artisan filament:assets \
    && php artisan storage:link

ENTRYPOINT ["sh", "docker/demo/entrypoint.sh"]
CMD ["php-fpm"]

FROM nginx:1.30-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=prod /var/www/html/public /var/www/html/public
COPY --from=prod /var/www/html/storage/app/public /var/www/html/storage/app/public
