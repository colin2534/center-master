FROM geoflow-company:25e42f0
RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg libjpeg62-turbo-dev libpng-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install -j2 bcmath pdo_mysql gd \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/app
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader
COPY . .
RUN COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-interaction --optimize --no-scripts \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT []
CMD ["php-fpm"]
