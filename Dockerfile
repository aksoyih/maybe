# The playground
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json ./
COPY src src
RUN composer install --no-dev --classmap-authoritative --no-interaction --ignore-platform-req=php

FROM php:8.4-apache
RUN pecl install apcu && docker-php-ext-enable apcu \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && sed -i 's|/var/www/html|/app/playground/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /app/playground/public>\n  Require all granted\n</Directory>\nServerTokens Prod\nPassEnv OPENROUTER_API_KEY MAYBE_MODEL\n' > /etc/apache2/conf-enabled/playground.conf
WORKDIR /app
COPY --from=vendor /app/vendor vendor
COPY src src
COPY playground playground
