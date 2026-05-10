FROM php:8.4-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    git \
    curl \
    libzip-dev \
    zip \
    unzip \
    mysql-client \
    $PHPIZE_DEPS \
    rabbitmq-c-dev

# PHP extensions
RUN docker-php-ext-install \
    pdo_mysql \
    zip

# Redis extension
RUN pecl install redis \
    && docker-php-ext-enable redis

# AMQP extension (optional but likely needed)
RUN pecl install amqp \
    && docker-php-ext-enable amqp

# Install composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY . .

# Install dependencies
RUN composer install --no-scripts --no-autoloader --prefer-dist

RUN composer dump-autoload --optimize

RUN mkdir -p var/cache var/log \
    && chmod -R 777 var

RUN chown -R www-data:www-data /app

USER www-data

EXPOSE 9000

CMD ["php-fpm"]
