# syntax=docker/dockerfile:1

# Exporter of the presentations (ADR 0016): Chromium (Playwright) and pptxgenjs. Opens the published
# deck with a short export token; gets no database credential and no platform secret.
FROM mcr.microsoft.com/playwright:v1.65.0-noble
WORKDIR /app
COPY .docker/exporter/package.json .docker/exporter/package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund
COPY .docker/exporter/server.mjs .docker/exporter/job.mjs .docker/exporter/render.mjs .docker/exporter/pptx.mjs ./
USER pwuser
EXPOSE 8080
CMD ["node", "server.mjs"]
