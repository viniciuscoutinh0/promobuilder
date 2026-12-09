// What the platform may ask the exporter: the address of a deck's export view, a token, a format.

export const TYPES = {
  pptx: "application/vnd.openxmlformats-officedocument.presentationml.presentation",
  pdf: "application/pdf",
};

/** The job, or null: only an http(s) address of the deck's export view and a known format. */
export function parseJob(body) {
  if (typeof body?.url !== "string" || typeof body?.token !== "string" || !(body?.format in TYPES)) return null;
  let url;
  try {
    url = new URL(body.url);
  } catch {
    return null;
  }
  if (!["http:", "https:"].includes(url.protocol) || url.username || url.password || !url.searchParams.has("exportar")) return null;
  if (body.token.length < 32 || body.token.length > 128) return null;
  return { url: url.href, token: body.token, format: body.format };
}

