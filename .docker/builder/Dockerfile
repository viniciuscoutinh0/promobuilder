# syntax=docker/dockerfile:1

# Build agent for the generated React apps. Runs untrusted project code, so it gets no
# secrets, no database access and only the volumes it needs (see compose files).
FROM node:22-alpine
RUN apk add --no-cache git tar
WORKDIR /template
COPY resources/project-template/package.json resources/project-template/package-lock.json ./
RUN npm ci --no-audit --no-fund && chown -R node:node /template
COPY .docker/builder/vite.platform.config.mjs .docker/builder/vitest.platform.config.mjs .docker/builder/vitest.setup.mjs /template/
COPY resources/project-template/src/lib/promobuilder.ts resources/project-template/src/lib/promobuilder-fake.ts /template/src/lib/
COPY resources/project-template/src/vitest-env.d.ts /template/src/vitest-env.d.ts
WORKDIR /app
COPY .docker/builder/package.json .docker/builder/package-lock.json ./
RUN npm ci --no-audit --no-fund --omit=dev
COPY .docker/builder/visual/ /app/visual/
COPY .docker/builder/checks/ /app/checks/
COPY .docker/builder/server.mjs .docker/builder/checker.mjs /app/
USER node
ENV NODE_ENV=production PORT=8080
EXPOSE 8080
CMD ["node", "/app/server.mjs"]
