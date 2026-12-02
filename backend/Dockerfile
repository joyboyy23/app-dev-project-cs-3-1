FROM serversideup/php:8.3-fpm-nginx

# Runs migrations and optimizes Laravel on every container start
ENV AUTORUN_ENABLED=true

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .

USER www-data
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
