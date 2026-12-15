// Opens one page of the published apps' nginx in its own Chromium context, as the exporter (ADR
// 0016). The page only reaches its own host: every other request is refused. A redirect of the
// page itself (the token refused, nginx sending to the login) is followed by Chromium without
// asking route(), so the page must end on its host.
import { contract } from "./contract.mjs";
import { deckUnavailable, timeout } from "./errors.mjs";

const { tokenHeader: TOKEN_HEADER } = contract.export;

/**
 * @template T
 * @param {import("playwright").Browser} browser
 * @param {{ url: string, token: string, viewport: { width: number, height: number }, deviceScaleFactor: number, reducedMotion?: "reduce" | "no-preference" }} options
 * @param {number} deadline epoch milliseconds the work must be done by
 * @param {(page: import("playwright").Page) => Promise<T>} use
 * @returns {Promise<T>}
 */
export async function withPage(browser, { url, token, viewport, deviceScaleFactor, reducedMotion = "no-preference" }, deadline, use) {
  const host = new URL(url).host;
  const context = await browser.newContext({
    viewport,
    deviceScaleFactor,
    reducedMotion,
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
    // route() does not see WebSockets: neither a deck nor a photo needs one.
    await context.routeWebSocket(/.*/, (socket) => socket.close());
    const page = await context.newPage();
    page.setDefaultTimeout(0);

    const response = await page.goto(url, { waitUntil: "load" });
    if (!response || !response.ok() || new URL(page.url()).host !== host) {
      throw deckUnavailable(`HTTP ${response?.status() ?? "no response"} at ${page.url()}`);
    }

    return await use(page);
  } catch (error) {
    if (timedOut) throw timeout();
    throw error;
  } finally {
    clearTimeout(timer);
    await context.close().catch(() => {});
  }
}
