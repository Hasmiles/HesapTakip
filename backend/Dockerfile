# Hesap API (Laravel) - Coolify "Dockerfile" build pack
#   Base directory: /backend   Port: 8080   Health check: /up
# Ayrıntılar: ../DEPLOY.md
FROM serversideup/php:8.4-fpm-nginx

USER root

# gd: PDF rapor (dompdf), intl/bcmath: genel; mariadb-client: php artisan hesap:backup (mysqldump)
RUN install-php-extensions gd intl bcmath \
    && apt-get update \
    && apt-get install -y --no-install-recommends mariadb-client \
    && rm -rf /var/lib/apt/lists/*

# TLS'i Traefik/Cloudflare yapar; konteyner düz HTTP 8080 dinler.
# Migration ve optimize, Coolify'ın "Post-deployment command" adımında çalışır (AUTORUN kapalı).
ENV PHP_OPCACHE_ENABLE=1 \
    SSL_MODE=off \
    AUTORUN_ENABLED=false \
    LOG_CHANNEL=stderr

USER www-data
WORKDIR /var/www/html

# Önce sadece bağımlılıklar (Docker katman önbelleği için)
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

# Uygulama kodu. Son adım package:discover çalıştırır; .env gerekmez
# (canlı ortam kontrolü sadece HTTP isteklerinde yapılır).
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p storage/app/backups storage/app/private storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

# Açılışta ayar kontrolü: eksik ayarların ADLARI Coolify loglarına yazılır.
COPY --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/

EXPOSE 8080

# /up veritabanına bakmaz: DB kısa süre giderse konteyner gereksiz yere yeniden başlamaz.
# Canlı ortam ayarları eksikse /up 500 döner ve yeni sürüm trafiğe alınmaz.
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up > /dev/null || exit 1
