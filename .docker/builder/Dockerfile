# syntax=docker/dockerfile:1

# Build agent for the generated React apps. Runs untrusted project code, so it gets no
# secrets, no database access and only the volumes it needs (see compose files).
FROM node:22-alpine
# Same UID/GID as the PHP containers (APP_UID/APP_GID): deploy-app hands storage/ to that user on
# every deploy, and this container writes storage/app/builds. Same remap as the PHP stages.
ARG APP_UID=1000
ARG APP_GID=1000
RUN if [ "$APP_UID" != 1000 ] || [ "$APP_GID" != 1000 ]; then \
        sed -i "s/^node:x:1000:1000:/node:x:${APP_UID}:${APP_GID}:/" /etc/passwd \
        && sed -i "s/^node:x:1000:/node:x:${APP_GID}:/" /etc/group \
        && chown -R node:node /home/node; \
    fi
RUN apk add --no-cache git tar
WORKDIR /template
COPY resources/project-template/package.json resources/project-template/package-lock.json ./
RUN npm ci --no-audit --no-fund && chown -R node:node /template
COPY .docker/builder/vite.platform.config.mjs .docker/builder/vitest.platform.config.mjs .docker/builder/vitest.setup.mjs /template/
COPY resources/project-template/src/lib/promobuilder.ts resources/project-template/src/lib/promobuilder-fake.ts /template/src/lib/
COPY resources/project-template/src/vitest-env.d.ts /template/src/vitest-env.d.ts
# Every kind of project builds with the app template's node_modules. What differs per kind: the
# packages it may use and its platform files (kindPlatformFiles in contract.json; the builder refuses
# to start without them).
COPY resources/project-template/package.json /template/kinds/app/package.json
COPY resources/deck-template/package.json /template/kinds/deck/package.json
COPY resources/deck-template/src/deck/ /template/kinds/deck/src/deck/
COPY resources/deck-template/src/App.tsx resources/deck-template/src/main.tsx /template/kinds/deck/src/
# The deck's main.tsx sets the theme through it; older decks carry a theme.ts of their own.
COPY resources/project-template/src/lib/theme.ts /template/kinds/deck/src/lib/theme.ts
WORKDIR /app
COPY .docker/builder/package.json .docker/builder/package-lock.json ./
RUN npm ci --no-audit --no-fund --omit=dev
COPY .docker/builder/visual/ /app/visual/
COPY .docker/builder/checks/ /app/checks/
COPY .docker/builder/server.mjs .docker/builder/checker.mjs .docker/builder/contract.mjs .docker/builder/contract.json .docker/builder/db-files.mjs .docker/builder/email-files.mjs .docker/builder/data-sources.mjs /app/
# Where contract.mjs reads it, as in the repository: ../../resources from this folder.
COPY resources/deck-template/src/deck/contract.json /resources/deck-template/src/deck/contract.json
USER node
ENV NODE_ENV=production PORT=8080
EXPOSE 8080
CMD ["node", "/app/server.mjs"]
