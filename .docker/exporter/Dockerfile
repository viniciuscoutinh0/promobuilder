# syntax=docker/dockerfile:1

# Exporter of the presentations (ADR 0016): Chromium (Playwright) and pptxgenjs. Opens the published
# deck with a short export token; gets no database credential and no platform secret.
FROM mcr.microsoft.com/playwright:v1.65.0-noble AS fonts
RUN apt-get update && apt-get install -y --no-install-recommends python3-fonttools python3-brotli && rm -rf /var/lib/apt/lists/*
WORKDIR /build
COPY .docker/exporter/package.json .docker/exporter/package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund
RUN mkdir /fonts && for font in node_modules/@fontsource/geist/files/geist-latin-*-normal.woff2; do \
      python3 -c "import sys; from fontTools.ttLib import TTFont; f = TTFont(sys.argv[1]); f.flavor = None; f.save(sys.argv[2])" "$font" "/fonts/$(basename "$font" .woff2).ttf"; \
    done

FROM mcr.microsoft.com/playwright:v1.65.0-noble
WORKDIR /app
COPY .docker/exporter/package.json .docker/exporter/package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund
# The deck asks Google Fonts for Geist, a host the page may not reach here: Chromium then finds the
# same family among the system fonts, which it reads only as TrueType.
COPY --from=fonts /fonts/ /usr/share/fonts/geist/
RUN fc-cache -f
COPY .docker/exporter/*.mjs ./
RUN rm -f ./*.test.mjs
# Where contract.mjs reads it, as in the repository: ../../resources from this folder.
COPY resources/deck-template/src/deck/contract.json /resources/deck-template/src/deck/contract.json
USER pwuser
EXPOSE 8080
CMD ["node", "server.mjs"]
