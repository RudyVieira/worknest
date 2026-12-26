FROM php:8.3-fpm

# Arguments
ARG user=www
ARG uid=1000

# Installation des dépendances système
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    zip \
    unzip \
    libicu-dev \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libwebp-dev \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Installation des extensions PHP
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip intl

# Installation de l'extension Redis via PECL
RUN pecl install redis \
    && docker-php-ext-enable redis

# Installation de Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Création de l'utilisateur système
RUN useradd -G www-data,root -u $uid -d /home/$user $user
RUN mkdir -p /home/$user/.composer && \
    chown -R $user:$user /home/$user

# Réglages PHP
COPY docker/php/dev.ini /usr/local/etc/php/conf.d/zz-worknest.ini

# Configuration du répertoire de travail
WORKDIR /var/www/html
RUN chown $user:$user /var/www/html

# À partir d'ici tout est fait par l'utilisateur applicatif : vendor/ lui
# appartient, ce qui permet de relancer Composer dans le conteneur.
USER $user

# Dépendances PHP (couche mise en cache tant que composer.lock ne change pas)
COPY --chown=$user:$user composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader

# Copie des fichiers de l'application
COPY --chown=$user:$user . /var/www/html
RUN composer dump-autoload --optimize \
    && chmod -R 775 storage bootstrap/cache

# Exposition du port
EXPOSE 9000

CMD ["php-fpm"]
