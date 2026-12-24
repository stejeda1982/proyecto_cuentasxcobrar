# T0.8 / T5.7 — Imagen de la aplicación (PHP-FPM 8.4 con ext-ldap y
# ext-redis, opcache afinado para producción y cachés precompiladas).
FROM php:8.4-fpm-alpine

# Dependencias del sistema y extensiones que requiere el stack
# (mbstring, pdo_pgsql, ldap para el directorio corporativo, redis para
# cache/sesiones en staging, opcache para el rendimiento de producción).
RUN apk add --no-cache icu-dev libzip-dev oniguruma-dev openldap-dev $PHPIZE_DEPS \
    && docker-php-ext-install intl pdo_pgsql ldap bcmath zip opcache \
    && pecl install redis \
    && docker-php-ext-enable redis

# T5.7 — Configuración de producción de opcache (RNF-PER-01):
# timestamps desactivados (el código no cambia en runtime) y JIT fuera.
RUN { \
    echo "opcache.enable=1"; \
    echo "opcache.enable_cli=0"; \
    echo "opcache.memory_consumption=256"; \
    echo "opcache.interned_strings_buffer=16"; \
    echo "opcache.max_accelerated_files=20000"; \
    echo "opcache.validate_timestamps=0"; \
    echo "opcache.save_comments=1"; \
    echo "opcache.fast_shutdown=1"; \
  } > /usr/local/etc/php/conf.d/opcache-prod.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Dependencias primero (capa cacheable).
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-req=ext-ldap || composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# Código de la aplicación.
COPY . .
# T5.7 — Cachés precompiladas en la imagen: config, rutas y vistas
# (no de fachadas de entorno que cambien por despliegue).
RUN composer dump-autoload -o \
    && php artisan config:cache || true \
    && php artisan route:cache || true \
    && php artisan view:cache || true

RUN chown -R www-data:www-data storage bootstrap/cache

USER www-data

EXPOSE 9000
CMD ["php-fpm"]
