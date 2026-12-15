// Photographs a preview build for the project's thumbnail (docs/design.md, fatia 11). The token
// serves the build's files only: the gateway refuses it, so the app shows no data.
import { withPage } from "./page.mjs";

// The card's 16:10 at the width of a laptop screen.
const VIEWPORT = { width: 1280, height: 800 };

// After the load event the app still fetches its data (refused here) and renders: wait for the
// network to go quiet, but never longer than this.
const SETTLE_MS = 5_000;

/**
 * @param {import("playwright").Browser} browser
 * @param {{ url: string, token: string }} job
 * @param {number} deadline epoch milliseconds the photo must be ready by
 * @returns {Promise<Buffer>} a JPEG
 */
export function screenshot(browser, { url, token }, deadline) {
  return withPage(browser, { url, token, viewport: VIEWPORT, deviceScaleFactor: 1, reducedMotion: "reduce" }, deadline, async (page) => {
    await page.waitForLoadState("networkidle", { timeout: SETTLE_MS }).catch(() => {});
    await page.evaluate(() => document.fonts.ready);
    return page.screenshot({ type: "jpeg", quality: 80 });
  });
}
