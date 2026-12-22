ARG PHP=8.1
FROM php:${PHP}-apache
RUN apt-get update -qq && apt-get install -yqq --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev >/dev/null \
 && docker-php-ext-configure gd --with-jpeg --with-webp >/dev/null && docker-php-ext-install -j4 gd zip exif >/dev/null \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && a2enmod rewrite >/dev/null \
 && printf '<Directory /var/www/html>\nAllowOverride All\n</Directory>\n' > /etc/apache2/conf-enabled/fk.conf
