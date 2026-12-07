# syntax=docker/dockerfile:1

ARG BASE_IMAGE=ghcr.io/promofarma-web/php84-mssql
ARG BASE_TAG=2.1.0

# Ambiente de desenvolvimento: código entra via volume (ver compose.override.yaml).
FROM ${BASE_IMAGE}:${BASE_TAG}-dev AS dev
# Alinha o UID/GID do usuário developer (1000 na imagem base) com o dono dos arquivos no host.
ARG APP_UID=1000
ARG APP_GID=1000
USER root
# Alpine's ICU carries only a handful of locales: without the full data, intl formats pt-BR numbers
# and amounts the American way (1,284 and $2.00 instead of 1.284 and US$ 2,00).
RUN apk add --no-cache icu-data-full
RUN if [ "$APP_UID" != 1000 ] || [ "$APP_GID" != 1000 ]; then \
        sed -i "s/^developer:x:1000:1000:/developer:x:${APP_UID}:${APP_GID}:/" /etc/passwd \
        && sed -i "s/^developer:x:1000:/developer:x:${APP_GID}:/" /etc/group \
        && find / -xdev \( -user 1000 -o -group 1000 \) -exec chown -h developer:developer {} + ; \
    fi
USER developer

# Dependências PHP de produção.
# O livewire/flux-pro vem de um repositório privado: as credenciais (auth.json) entram como build
# secret "composer_auth" (ver compose.prod.yaml) e não ficam gravadas em nenhuma camada da imagem.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN --mount=type=secret,id=composer_auth,required=true \
    COMPOSER_AUTH="$(cat /run/secrets/composer_auth)" \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts

# Assets front-end. O app.css importa o CSS do Flux de vendor/.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
COPY --from=vendor /app/vendor ./vendor
# The .env stays out of the build context (.dockerignore): Vite bakes the Reverb settings into the
# bundle from these args (compose.prod.yaml reads them from the server's .env). Public values only.
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
RUN npm run build

# Imagem PHP-FPM de produção: código imutável dentro da imagem.
FROM ${BASE_IMAGE}:${BASE_TAG} AS prod
# Mesmo remapeamento do estágio dev; precisa vir antes dos COPY --chown.
ARG APP_UID=1000
ARG APP_GID=1000
USER root
# A imagem base de produção não traz o que a imagem -dev já tem: git (um repositório por projeto,
# app/Services/Workspace), pdo_sqlite (o banco próprio de cada app, app/Services/AppData) e os
# dados completos do ICU (números e valores no formato pt-BR).
RUN apk add --no-cache git php84-pdo_sqlite icu-data-full
RUN if [ "$APP_UID" != 1000 ] || [ "$APP_GID" != 1000 ]; then \
        sed -i "s/^developer:x:1000:1000:/developer:x:${APP_UID}:${APP_GID}:/" /etc/passwd \
        && sed -i "s/^developer:x:1000:/developer:x:${APP_GID}:/" /etc/group \
        && find / -xdev \( -user 1000 -o -group 1000 \) -exec chown -h developer:developer {} + ; \
    fi
USER developer
# Limites de upload dos arquivos do projeto (até 20 MB).
COPY .docker/php/uploads.ini /etc/php84/conf.d/zz-uploads.ini
COPY --chown=developer:developer --from=vendor /app /var/www/html
COPY --chown=developer:developer --from=assets /app/public/build /var/www/html/public/build
RUN php artisan package:discover --ansi \
    && php artisan storage:link --force

# Nginx de produção: arquivos estáticos de public/ dentro da imagem.
FROM nginx:1.31.8-alpine-slim AS nginx
COPY .docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=prod /var/www/html/public /var/www/html/public
