FROM composer:2.11.4@sha256:872f2298b722b665f5f3e6d8589d77fdc37f509da946e6835e59d08b86d0f9d6 AS composer-binary

FROM node:24.24.0-bookworm-slim@sha256:115c0283a4266dd3efe6c0cd3841738842d8fd66fb8b4fd2eebbaee2ff7d27b8 AS node-deps
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci

FROM node-deps AS assets
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

FROM node-deps AS e2e
ENV PLAYWRIGHT_BROWSERS_PATH=/opt/playwright
RUN ./node_modules/.bin/playwright install --with-deps --only-shell chromium \
    && rm -rf /var/lib/apt/lists/*
COPY eslint.config.js ./
COPY resources/js ./resources/js
COPY tests/fixtures ./tests/fixtures
COPY tests/highlights.test.mjs ./tests/
COPY tests/integration ./tests/integration
USER node
CMD ["npm", "run", "test:integrated"]

FROM php:8.4.29-fpm-bookworm@sha256:6a42d33ea0918e5702e588201c6cea2adfb5161c70002fb4f21600c8c5e54605 AS php-runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pcntl \
    && pecl install redis-6.3.0 \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove libpq-dev \
    && apt-get install -y --no-install-recommends libpq5 \
    && rm -rf /tmp/pear /var/lib/apt/lists/*
COPY docker/php/php.ini /usr/local/etc/php/conf.d/cine.ini
COPY docker/php/www-cine.conf /usr/local/etc/php-fpm.d/zz-cine.conf
ENV CINE_FPM_MAX_CHILDREN=8
WORKDIR /app

FROM php-runtime AS php-tools
COPY --from=composer-binary /usr/bin/composer /usr/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/*
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/composer-cache

FROM php-tools AS php-source
ARG CINE_REVISION
COPY artisan composer.json composer.lock ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY public/index.php ./public/index.php
COPY resources/views ./resources/views
COPY resources/fonts/*.txt ./resources/fonts/
COPY routes ./routes
COPY --from=assets /app/public/build ./public/build
RUN printf '%s\n' "$CINE_REVISION" > REVISION \
    && mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage

FROM php-source AS php-prod-deps
RUN --mount=type=cache,target=/tmp/composer-cache composer install --no-dev --no-interaction --no-progress --prefer-dist --classmap-authoritative

FROM php-source AS php-test
COPY phpunit.xml phpstan.neon ./
COPY tests/Pest.php tests/TestCase.php ./tests/
COPY tests/Feature ./tests/Feature
COPY tests/fixtures/catalog-cover.png ./cine-fixtures/catalog-cover.png
RUN --mount=type=cache,target=/tmp/composer-cache composer install --no-interaction --no-progress --prefer-dist \
    && touch .env.testing \
    && mkdir -p vendor/pestphp/pest-plugin-mutate/.temp/pest-mutate-cache \
    && chown -R www-data:www-data vendor/pestphp/pest-plugin-mutate/.temp
USER www-data

FROM php-runtime AS app
ARG CINE_REVISION
LABEL org.opencontainers.image.revision=$CINE_REVISION
COPY --from=php-source /app /app
COPY --from=php-prod-deps /app/vendor ./vendor
COPY --from=php-prod-deps /app/bootstrap/cache ./bootstrap/cache
USER www-data
# Build environment-dependent caches in the container's private tmpfs on each start.
CMD ["sh", "-ec", "umask 077; export APP_CONFIG_CACHE=/tmp/cine-config.php APP_ROUTES_CACHE=/tmp/cine-routes.php; php artisan config:cache; php artisan route:cache; php artisan view:cache; exec php-fpm -F"]

FROM nginx:1.30.9-alpine@sha256:83cc137be6094da4a311e2882a048eb15d463ff06250f4c05dd611d27468bdce AS web
ARG CINE_REVISION
LABEL org.opencontainers.image.revision=$CINE_REVISION
COPY docker/nginx/default.conf /etc/nginx/nginx.conf
COPY --from=assets /app/public/build /app/public/build
RUN rm -rf /usr/share/nginx/html /etc/nginx/conf.d/default.conf
USER nginx
EXPOSE 8080
STOPSIGNAL SIGQUIT
ENTRYPOINT ["nginx"]
CMD ["-g", "daemon off;"]
