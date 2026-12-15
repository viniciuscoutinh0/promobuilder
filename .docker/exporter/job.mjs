// What the platform may ask the exporter: the address of a deck's export view, a token, a format
// and how long it has; or the address of a preview to photograph, a token and how long it has.
import { contract } from "./contract.mjs";

export const TYPES = contract.export.formats;

const MAX_TIMEOUT_MS = 10 * 60_000;

/** The job, or null: only an http(s) address of the deck's export view and a known format. */
export function parseJob(body) {
  if (!Object.hasOwn(TYPES, body?.format)) return null;
  const job = parseShot(body);
  if (job === null || !new URL(job.url).searchParams.has(contract.export.query)) return null;
  return { ...job, format: body.format };
}

/** The photo of a preview, or null: only an http(s) address without credentials, a token and a time limit. */
export function parseShot(body) {
  if (typeof body?.url !== "string" || typeof body?.token !== "string") return null;
  if (!Number.isInteger(body.timeoutMs) || body.timeoutMs <= 0 || body.timeoutMs > MAX_TIMEOUT_MS) return null;
  let url;
  try {
    url = new URL(body.url);
  } catch {
    return null;
  }
  if (!["http:", "https:"].includes(url.protocol) || url.username || url.password) return null;
  if (body.token.length < 32 || body.token.length > 128) return null;
  return { url: url.href, token: body.token, timeoutMs: body.timeoutMs };
}
