# ==============================================================================
# Dockerfile para Senselab Core API (Multi-Stage Hardened PHP-FPM 8.4)
# ==============================================================================
# FASE 46 Hardening:
#   - Base images fijadas por SHA-256 digest inmutable
#   - Zero paquetes *-dev y zero git en el stage final de runtime
#   - Código fuente propiedad de root:laravel (solo lectura para runtime)
#   - Únicamente storage/ y bootstrap/cache/ escribibles por usuario no-root laravel
# ==============================================================================

# Etapa 1: Dependencias de Composer
FROM php:8.4-alpine@sha256:27dfa2ee8fca616cd19da27b5e14393f0345e531a258d19182fbb0534b17353f AS composer

COPY --from=composer/composer:2-bin@sha256:d3e0428ae2845c9a97ffc106720a3eacd8316729f976b760b29c226a84fce6af /composer /usr/bin/composer

RUN apk add --no-cache \
    unzip \
    freetype-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) bcmath gd zip

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --no-autoloader \
    --prefer-dist \
    --optimize-autoloader

COPY . .

RUN composer dump-autoload --optimize --classmap-authoritative

# Etapa 2: Imagen final PHP-FPM endurecida (sin *-dev ni git)
FROM php:8.4-fpm-alpine@sha256:57e11f3282d8978c74629518f5cce25014e8bd9e82f5d3544ca331950b5573c

LABEL maintainer="Senselab <deadmooncr@gmail.com>"
LABEL version="6.0.0"
LABEL description="Senselab Core API - ERP System (Hardened Production Runtime)"
LABEL org.opencontainers.image.title="Senselab Core API"
LABEL org.opencontainers.image.description="Senselab Core API - ERP System (Hardened Production Runtime)"
LABEL org.opencontainers.image.version="6.0.0"
LABEL org.opencontainers.image.vendor="Sistemas Senselab"
LABEL org.opencontainers.image.licenses="Proprietary"

# Instalar únicamente librerías de runtime + compilar extensiones en deps virtuales que se purgan
RUN apk add --no-cache \
    bash \
    curl \
    freetype \
    icu-libs \
    libjpeg-turbo \
    libpng \
    libpq \
    libzip \
    mariadb-client \
    oniguruma \
    unzip \
    zip \
    && apk add --no-cache --virtual .build-deps \
    $PHPIZE_DEPS \
    freetype-dev \
    icu-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libzip-dev \
    linux-headers \
    oniguruma-dev \
    postgresql-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
    bcmath \
    exif \
    gd \
    intl \
    mbstring \
    opcache \
    pdo \
    pdo_mysql \
    pdo_pgsql \
    pcntl \
    zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/pear

# XDebug solo para desarrollo explícito (nunca habilitado en producción)
ARG INSTALL_XDEBUG=false
RUN if [ "$INSTALL_XDEBUG" = "true" ]; then \
    apk add --no-cache --virtual .xdebug-deps $PHPIZE_DEPS linux-headers \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug \
    && apk del .xdebug-deps \
    && rm -rf /tmp/pear; \
    fi

# Configuración de PHP personalizada
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini
COPY docker/php/php-fpm.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/php/xdebug.ini /tmp/xdebug.ini

RUN if [ "$INSTALL_XDEBUG" = "true" ]; then \
    cp /tmp/xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini; \
    fi \
    && rm -f /tmp/xdebug.ini

# Crear usuario no-root para Laravel
RUN addgroup -g 1000 -S laravel && \
    adduser -u 1000 -G laravel -s /bin/bash -D -S laravel

WORKDIR /var/www/html

# Copiar código como solo lectura para runtime (root:laravel 755)
COPY --from=composer --chown=root:laravel /app /var/www/html

# Únicamente storage/ y bootstrap/cache/ con permisos de escritura para laravel
RUN mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && chown -R root:laravel /var/www/html \
    && chmod -R 755 /var/www/html \
    && chown -R laravel:laravel /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

USER laravel

EXPOSE 9000

HEALTHCHECK --interval=30s --timeout=3s --start-period=40s \
    CMD php-fpm -t || exit 1

CMD ["php-fpm"]
