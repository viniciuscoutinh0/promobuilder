// Opens the published deck in Chromium as the exporter (ADR 0016) and turns it into a PDF or an
// editable .pptx. The page only reaches the deck's own host: every other request is refused. A
// redirect of the page itself (the token refused, nginx sending to the login) is followed by
// Chromium without asking route(), so the page must end on the deck's host.
import { contract } from "./contract.mjs";
import { deckUnavailable, timeout, unsupported } from "./errors.mjs";
import { buildPptx, THEME_COLORS } from "./pptx.mjs";

const { global: EXPORT_GLOBAL, slideAttribute: SLIDE_ATTRIBUTE, tokenHeader: TOKEN_HEADER } = contract.export;

/**
 * @param {import("playwright").Browser} browser
 * @param {{ url: string, token: string, format: "pptx" | "pdf" }} job
 * @param {number} deadline epoch milliseconds the file must be ready by
 * @returns {Promise<Buffer>}
 */
export async function render(browser, { url, token, format }, deadline) {
  const host = new URL(url).host;
  const context = await browser.newContext({
    viewport: { width: contract.slide.width, height: contract.slide.height },
    deviceScaleFactor: 2,
    locale: "pt-BR",
    timezoneId: "America/Sao_Paulo",
    extraHTTPHeaders: { [TOKEN_HEADER]: token },
    serviceWorkers: "block",
  });

  // The one time limit: at the deadline the context closes, and every step still waiting on it fails.
  let timedOut = false;
  const timer = setTimeout(() => {
    timedOut = true;
    context.close().catch(() => {});
  }, deadline - Date.now());

  try {
    await context.route("**/*", (route) => (new URL(route.request().url()).host === host ? route.continue() : route.abort("blockedbyclient")));
    // route() does not see WebSockets: a deck never needs one.
    await context.routeWebSocket(/.*/, (socket) => socket.close());
    const page = await context.newPage();
    page.setDefaultTimeout(0);

    const response = await page.goto(url, { waitUntil: "load" });
    if (!response || !response.ok() || new URL(page.url()).host !== host) {
      throw deckUnavailable(`HTTP ${response?.status() ?? "no response"} at ${page.url()}`);
    }

    await page.waitForFunction((name) => window[name] !== undefined, EXPORT_GLOBAL);
    await page.evaluate(() => document.fonts.ready);

    if (format === "pdf") {
      return await page.pdf({ preferCSSPageSize: true, printBackground: true });
    }

    const deck = await page.evaluate((name) => window[name], EXPORT_GLOBAL);
    const palette = await page.evaluate(readPalette, THEME_COLORS);
    const missing = THEME_COLORS.filter((name) => !palette[name]);
    if (missing.length > 0) throw unsupported(`theme without ${missing.join(", ")}`);

    const pictures = { wordmark: await picture(page, await page.evaluate(visibleWordmark, contract.export.wordmarkAttribute)), images: {}, shots: {} };
    for (const [index, slide] of deck.slides.entries()) {
      if (slide.layout === "image") {
        pictures.images[index] = await picture(page, slide.image);
      }
      if (slide.layout === "custom") {
        const shot = await page.locator(`[${SLIDE_ATTRIBUTE}="${index}"]`).screenshot({ type: "png" });
        pictures.shots[index] = `data:image/png;base64,${shot.toString("base64")}`;
      }
    }

    return await buildPptx(deck, palette, pictures);
  } catch (error) {
    if (timedOut) throw timeout();
    throw error;
  } finally {
    clearTimeout(timer);
    await context.close().catch(() => {});
  }
}

// Runs in the page: the logo as the deck's theme shows it (red on light, white on dark).
function visibleWordmark(attribute) {
  return [...document.querySelectorAll(`img[${attribute}]`)].find((image) => image.offsetParent !== null)?.getAttribute("src") ?? undefined;
}

/** A file of the deck as a data URL with its size, or undefined when there is none or it does not load. */
async function picture(page, path) {
  if (!path) return undefined;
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
