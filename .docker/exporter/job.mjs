// What the platform may ask the exporter: the address of a deck's export view, a token, a format
// and how long it has.
import { contract } from "./contract.mjs";

export const TYPES = contract.export.formats;

const MAX_TIMEOUT_MS = 10 * 60_000;

/** The job, or null: only an http(s) address of the deck's export view and a known format. */
export function parseJob(body) {
  if (typeof body?.url !== "string" || typeof body?.token !== "string" || !Object.hasOwn(TYPES, body?.format)) return null;
  if (!Number.isInteger(body.timeoutMs) || body.timeoutMs <= 0 || body.timeoutMs > MAX_TIMEOUT_MS) return null;
  let url;
  try {
    url = new URL(body.url);
  } catch {
    return null;
  }
  if (!["http:", "https:"].includes(url.protocol) || url.username || url.password || !url.searchParams.has(contract.export.query)) return null;
  if (body.token.length < 32 || body.token.length > 128) return null;
  return { url: url.href, token: body.token, format: body.format, timeoutMs: body.timeoutMs };
}
