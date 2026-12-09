// Opens the published deck in Chromium as the exporter (ADR 0016) and turns it into a PDF or an
// editable .pptx. The page only reaches the deck's own host: every other request is refused.
import { buildPptx } from "./pptx.mjs";

export const EXPORT_HEADER = "X-PB-Export";

/** CSS variables of the theme the .pptx needs, read as hex colors from the page. */
const PALETTE = [
  "background",
  "foreground",
  "muted-foreground",
  "border",
  "card",
  "chart-1",
  "chart-2",
  "chart-3",
  "chart-4",
  "chart-5",
  "pf-brand",
  "pf-brand-tint",
  "pf-brand-line",
  "pf-green-strong",
  "pf-danger-texto",
  "pf-danger-bg",
];

export class ExportError extends Error {}

export class TimeoutExceeded extends Error {
  constructor() {
    super("A exportação passou do tempo limite.");
  }
}

/**
 * @param {import("playwright").Browser} browser
 * @param {{ url: string, token: string, format: "pptx" | "pdf", timeoutMs: number }} job
 * @returns {Promise<Buffer>}
 */
export async function render(browser, { url, token, format, timeoutMs }) {
  const host = new URL(url).host;
  const context = await browser.newContext({
    viewport: { width: 1280, height: 720 },
    deviceScaleFactor: 2,
    locale: "pt-BR",
    timezoneId: "America/Sao_Paulo",
    extraHTTPHeaders: { [EXPORT_HEADER]: token },
    serviceWorkers: "block",
  });

  // At the time limit the context closes, and every step still waiting on it fails.
  let timedOut = false;
  const timer = setTimeout(() => {
    timedOut = true;
    context.close().catch(() => {});
  }, timeoutMs);

  try {
    await context.route("**/*", (route) => (new URL(route.request().url()).host === host ? route.continue() : route.abort("blockedbyclient")));
    // route() does not see WebSockets: a deck never needs one.
    await context.routeWebSocket(/.*/, (socket) => socket.close());
    const page = await context.newPage();
    page.setDefaultTimeout(timeoutMs);

    const response = await page.goto(url, { waitUntil: "load" });
    if (!response || !response.ok()) {
      throw new ExportError(`O deck publicado não abriu para a exportação (HTTP ${response?.status() ?? "sem resposta"}).`);
    }

    await page.waitForFunction(() => window.__PB_DECK_EXPORT__ !== undefined);
    await page.evaluate(() => document.fonts.ready);

    if (format === "pdf") {
      return await page.pdf({ preferCSSPageSize: true, printBackground: true });
    }

    const deck = await page.evaluate(() => window.__PB_DECK_EXPORT__);
    const palette = await page.evaluate(readPalette, PALETTE);
    const pictures = { wordmark: await picture(page, `/brand/${deck.theme === "escuro" ? "wordmark-branco" : "wordmark"}.png`), images: {}, shots: {} };

    for (const [index, slide] of deck.slides.entries()) {
      if (slide.layout === "image") {
        pictures.images[index] = await picture(page, slide.image);
      }
      if (slide.layout === "custom") {
        const shot = await page.locator(`[data-export-slide="${index}"]`).screenshot({ type: "png" });
        pictures.shots[index] = `data:image/png;base64,${shot.toString("base64")}`;
      }
    }

    return await buildPptx(deck, palette, pictures);
  } catch (error) {
    if (timedOut) throw new TimeoutExceeded();
    throw error;
  } finally {
    clearTimeout(timer);
    await context.close().catch(() => {});
  }
}

/** A file of the deck as a data URL with its size, or undefined when it does not load. */
async function picture(page, path) {
  return page.evaluate(async (src) => {
    const response = await fetch(src, { credentials: "same-origin" }).catch(() => null);
    if (!response?.ok) return undefined;
    const blob = await response.blob();
    const data = await new Promise((resolve) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result);
      reader.readAsDataURL(blob);
    });
    const image = new Image();
    image.src = data;
    await image.decode().catch(() => {});
    return image.naturalWidth > 0 ? { data, width: image.naturalWidth, height: image.naturalHeight } : undefined;
  }, path);
}

// Runs in the page: any CSS color (oklch included) to hex, through a canvas pixel.
function readPalette(names) {
  const styles = getComputedStyle(document.documentElement);
  const canvas = document.createElement("canvas");
  canvas.width = canvas.height = 1;
  const context = canvas.getContext("2d", { willReadFrequently: true });
  const palette = {};
  for (const name of names) {
    const value = styles.getPropertyValue(`--${name}`).trim();
    if (!value) continue;
    // Over the slide's background, so a translucent color comes out as it shows.
    context.fillStyle = styles.getPropertyValue("--background").trim() || "#fff";
    context.fillRect(0, 0, 1, 1);
    context.fillStyle = value;
    context.fillRect(0, 0, 1, 1);
    const [r, g, b] = context.getImageData(0, 0, 1, 1).data;
    palette[name] = [r, g, b].map((channel) => channel.toString(16).padStart(2, "0")).join("").toUpperCase();
  }
  return palette;
}
