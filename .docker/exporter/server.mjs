// Exporter of the presentations (ADR 0016): opens a published deck in Chromium with a short export
// token and answers with its .pptx or PDF. Holds no database credential and no platform secret:
// the token it gets reads one deck version as one person, through nginx's internal export port.
import { createServer } from "node:http";
import { timingSafeEqual } from "node:crypto";
import { chromium } from "playwright";
import { parseJob, TYPES } from "./job.mjs";
import { ExportError, render, TimeoutExceeded } from "./render.mjs";

const PORT = 8080;
const TOKEN = process.env.EXPORTER_TOKEN ?? "";
// Where *.apps.<domain> resolves inside this container: nginx on the exports network.
const NGINX_HOST = process.env.NGINX_HOST ?? "builder_http";
// Under the platform's 120 s, so the answer is a clear error and not a dropped connection.
const TIMEOUT_MS = Number(process.env.EXPORT_TIMEOUT_MS ?? 100_000);
const MAX_PARALLEL = Number(process.env.EXPORT_MAX_PARALLEL ?? 2);
const MAX_BODY = 16 * 1024;

if (TOKEN.length < 32) {
  console.error("EXPORTER_TOKEN must have at least 32 characters.");
  process.exit(1);
}

let browser = null;
async function sharedBrowser() {
  if (browser?.isConnected()) return browser;
  // Without Chromium's own sandbox (it needs user namespaces the container does not grant): the
  // container is the boundary (read-only, no volumes, no capabilities, only the exports network),
  // and the page reaches only the deck's host (render.mjs).
  browser = await chromium.launch({ args: [`--host-resolver-rules=MAP * ${NGINX_HOST}`] });
  return browser;
}

let running = 0;
const waiting = [];
async function slot() {
  if (running < MAX_PARALLEL) {
    running++;
    return;
  }
  await new Promise((resolve) => waiting.push(resolve));
}
function release() {
  const next = waiting.shift();
  if (next) next();
  else running--;
}

function authorized(request) {
  const given = Buffer.from(String(request.headers.authorization ?? "").replace(/^Bearer /, ""));
  const expected = Buffer.from(TOKEN);
  return given.length === expected.length && timingSafeEqual(given, expected);
}

function reply(response, status, error) {
  response.writeHead(status, { "Content-Type": "application/json" });
  response.end(JSON.stringify({ error }));
}

async function readJson(request) {
  let size = 0;
  const chunks = [];
  for await (const chunk of request) {
    size += chunk.length;
    if (size > MAX_BODY) throw new ExportError("Pedido grande demais.");
    chunks.push(chunk);
  }
  return JSON.parse(Buffer.concat(chunks).toString("utf8"));
}

const server = createServer(async (request, response) => {
  if (request.method === "GET" && request.url === "/health") {
    response.writeHead(204).end();
    return;
  }
  if (request.method !== "POST" || request.url !== "/export") return reply(response, 404, "Not found.");
  if (!authorized(request)) return reply(response, 401, "Unauthorized.");

  let job;
  try {
    job = parseJob(await readJson(request));
  } catch {
    job = null;
  }
  if (job === null) return reply(response, 422, "Invalid export request.");

  // The slot is held until render() settles: it closes its own browser context at the time limit.
  await slot();
  try {
    const file = await render(await sharedBrowser(), { ...job, timeoutMs: TIMEOUT_MS });
    response.writeHead(200, { "Content-Type": TYPES[job.format], "Content-Length": file.length });
    response.end(file);
  } catch (error) {
    console.error(`export failed: ${error?.message ?? error}`);
    if (error instanceof TimeoutExceeded || error?.name === "TimeoutError") return reply(response, 504, "A exportação passou do tempo limite.");
    return reply(response, error instanceof ExportError ? 422 : 500, error instanceof ExportError ? error.message : "A exportação falhou.");
  } finally {
    release();
  }
});

server.requestTimeout = TIMEOUT_MS + 15_000;
server.listen(PORT, () => console.log(`exporter listening on ${PORT}`));
