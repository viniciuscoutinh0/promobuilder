// Exporter of the presentations (ADR 0016): opens a published deck in Chromium with a short export
// token and answers with its .pptx or PDF. It also photographs a preview build for the project's
// thumbnail (/screenshot), with a token that serves the build's files only. Holds no database credential and no platform secret:
// the token it gets reads one deck version as one person, through nginx's internal export port.
// A failure answers {"error": code} (errors.mjs); the platform words it for the person.
import { createServer } from "node:http";
import { timingSafeEqual } from "node:crypto";
import { chromium } from "playwright";
import { ExportError, timeout } from "./errors.mjs";
import { parseJob, parseShot, TYPES } from "./job.mjs";
import { render } from "./render.mjs";
import { screenshot } from "./shot.mjs";

const PORT = 8080;
const TOKEN = process.env.EXPORTER_TOKEN ?? "";
// Where *.apps.<domain> resolves inside this container: nginx on the exports network.
const NGINX_HOST = process.env.NGINX_HOST ?? "";
// Chromium pages open at once; more wait their turn, within their own time limit.
const MAX_PARALLEL = 2;
const MAX_BODY = 16 * 1024;

if (TOKEN.length < 32) {
  console.error("EXPORTER_TOKEN must have at least 32 characters.");
  process.exit(1);
}
if (NGINX_HOST === "") {
  console.error("NGINX_HOST must name the nginx serving the published apps.");
  process.exit(1);
}

// One launch shared by the requests that arrive while Chromium starts.
let browser = null;
function sharedBrowser() {
  // Without Chromium's own sandbox (it needs user namespaces the container does not grant): the
  // container is the boundary (read-only, no volumes, no capabilities, only the exports network),
  // and the page reaches only the deck's host (render.mjs).
  browser ??= chromium.launch({ args: [`--host-resolver-rules=MAP * ${NGINX_HOST}`] }).then(
    (launched) => {
      launched.on("disconnected", () => (browser = null));
      return launched;
    },
    (error) => {
      browser = null;
      throw error;
    },
  );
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
    if (size > MAX_BODY) throw new ExportError("too_large", 413);
    chunks.push(chunk);
  }
  try {
    return JSON.parse(Buffer.concat(chunks).toString("utf8"));
  } catch (error) {
    throw new ExportError("invalid_json", 400, error.message);
  }
}

/**
 * Runs one job in a Chromium slot.
 * @template T
 * @param {{ timeoutMs: number } | null} job
 * @param {number} startedAt
 * @param {(browser: import("playwright").Browser, deadline: number) => Promise<T>} work
 * @returns {Promise<T>}
 */
async function inSlot(job, startedAt, work) {
  if (job === null) throw new ExportError("invalid_request", 422);

  // The time limit counts from the request: waiting for a slot spends it too.
  const deadline = startedAt + job.timeoutMs;
  await slot();
  try {
    if (Date.now() >= deadline) throw timeout();
    return await work(await sharedBrowser(), deadline);
  } finally {
    release();
  }
}

async function exportDeck(request) {
  const startedAt = Date.now();
  const job = parseJob(await readJson(request));
  return { file: await inSlot(job, startedAt, (browser, deadline) => render(browser, job, deadline)), type: TYPES[job.format] };
}

async function photographPreview(request) {
  const startedAt = Date.now();
  const job = parseShot(await readJson(request));
  return { file: await inSlot(job, startedAt, (browser, deadline) => screenshot(browser, job, deadline)), type: "image/jpeg" };
}

const ROUTES = { "/export": exportDeck, "/screenshot": photographPreview };

const server = createServer(async (request, response) => {
  if (request.method === "GET" && request.url === "/health") {
    response.writeHead(204).end();
    return;
  }
  const route = request.method === "POST" && Object.hasOwn(ROUTES, request.url) ? ROUTES[request.url] : undefined;
  if (route === undefined) return reply(response, 404, "not_found");
  if (!authorized(request)) return reply(response, 401, "unauthorized");

  try {
    const { file, type } = await route(request);
    response.writeHead(200, { "Content-Type": type, "Content-Length": file.length });
    response.end(file);
  } catch (error) {
    const failure = error instanceof ExportError ? error : new ExportError("failed", 500);
    console.error(`export failed: ${error?.stack ?? error}`);
    reply(response, failure.status, failure.code);
  }
});

server.listen(PORT, () => console.log(`exporter listening on ${PORT}`));
