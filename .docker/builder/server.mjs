// Build agent for generated React projects. Has no database access.
import { spawn } from "node:child_process";
import { timingSafeEqual } from "node:crypto";
import { cp, lstat, mkdtemp, mkdir, readdir, readFile, rm, symlink, writeFile } from "node:fs/promises";
import { createServer } from "node:http";
import { tmpdir } from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { askChecker, checksFailureKind, checksFailureLog, packForChecks } from "./checks/gate.mjs";
import { run } from "./checks/run.mjs";
import { APP_CONFIG, BUILD_CONFIG_PATTERN, buildDir, buildFailure, DECK, ID_PATTERN, isPlatformPath, KIND_PLATFORM_FILES, MAX_SOURCE_BYTES, PLATFORM_FILES, PROJECT_KINDS, TIMEOUTS, visualRefusal } from "./contract.mjs";
import { cssRefusal } from "./css-directives.mjs";
import { readDataSources } from "./data-sources.mjs";
import { readDbFiles } from "./db-files.mjs";
import { readEmailFiles, readRoutineFiles } from "./app-files.mjs";
import { withInstallTags } from "./install-tags.mjs";
import { applyField as applyDeckField, inspectField as inspectDeckField } from "./visual/deck-fields.mjs";
import { apply as applyVisualEdit, inspect as inspectElement } from "./visual/edit.mjs";

const PORT = Number(process.env.PORT ?? 8080);
const WORKSPACES = process.env.WORKSPACES_PATH ?? "/workspaces";
const BUILDS = process.env.BUILDS_PATH ?? "/builds";
const TEMPLATE = process.env.TEMPLATE_PATH ?? "/template";
const BUILD_TIMEOUT_MS = TIMEOUTS.buildMs;
const MAX_LOG_CHARS = 20_000;
const PLATFORM_CONFIG = path.join(TEMPLATE, "vite.platform.config.mjs");
// Where preview errors are posted: the Builder page embedding the preview.
const PLATFORM_ORIGIN = (() => {
  try {
    return new URL(process.env.PLATFORM_ORIGIN ?? "").origin;
  } catch {
    return "*";
  }
})();

const MAX_BUILD_BODY = 10_000;
// Only the platform may call the builder: the checker container shares a network with it and
// runs untrusted tests, which must not start builds that overwrite other projects' outputs.
const BUILDER_TOKEN = process.env.BUILDER_TOKEN ?? "";
if (BUILDER_TOKEN.length < 32) {
  console.error("BUILDER_TOKEN must be set to a random value of at least 32 characters.");
  process.exit(1);
}
const EXPECTED_AUTHORIZATION = Buffer.from(`Bearer ${BUILDER_TOKEN}`);

function authorized(request) {
  const given = Buffer.from(request.headers.authorization ?? "");
  return given.length === EXPECTED_AUTHORIZATION.length && timingSafeEqual(given, EXPECTED_AUTHORIZATION);
}
// The checker container (checker.mjs) and the time a check may take, upload included.
const CHECKER_URL = process.env.CHECKER_URL ?? "http://builder_checker:8080";
const CHECK_TIMEOUT_MS = TIMEOUTS.checkMs;
// A source file plus the edit, JSON-escaped.
const MAX_VISUAL_BODY = 3 * MAX_SOURCE_BYTES;
// Parsing and printing run on this process's event loop: few at a time, so builds keep going.
const MAX_VISUAL_CONCURRENCY = 2;
let visualRunning = 0;
const ELEMENT_PICKER = (await readFile(path.join(path.dirname(fileURLToPath(import.meta.url)), "visual/selector.js"), "utf8"))
  .replace("__PLATFORM_ORIGIN__", PLATFORM_ORIGIN)
  .replace("__DECK_FIELD_ATTRIBUTE__", DECK.field.attribute)
  .replace("__DECK_SOURCE__", DECK.source);

const TRACKER = await readFile(path.join(path.dirname(fileURLToPath(import.meta.url)), "tracker.js"), "utf8");

const SHA_PATTERN = /^[0-9a-f]{40}$/;

// What differs per kind of project, under TEMPLATE/kinds/<kind>: its package.json and its platform
// files. The app template's node_modules, in TEMPLATE, serves every kind, so the other templates
// only list packages it already installs (the platform's tests check it).
const kindTemplate = (kind, file = "") => path.join(TEMPLATE, "kinds", kind, file);
for (const kind of PROJECT_KINDS) {
  for (const file of KIND_PLATFORM_FILES[kind] ?? []) {
    await lstat(kindTemplate(kind, file)).catch(() => {
      console.error(`The image lacks ${file} of the ${kind} template.`);
      process.exit(1);
    });
  }
}

// The packages each kind of project may use: those of its template (ADR 0014).
async function templatePackages(kind) {
  const manifest = JSON.parse(await readFile(kindTemplate(kind, "package.json"), "utf8"));
  return new Set([...Object.keys(manifest.dependencies ?? {}), ...Object.keys(manifest.devDependencies ?? {})]);
}
const allowedPackages = Object.fromEntries(await Promise.all(PROJECT_KINDS.map(async (kind) => [kind, await templatePackages(kind)])));

const running = new Set();

// Injected into preview builds only: forwards uncaught errors to the Builder page that
// embeds the preview, which offers to fix them. Carries no data beyond the error itself.
const ERROR_REPORTER = `<script>(function () {
  if (window.parent === window) return;
  var sent = {};
  function report(message, stack) {
    var key = String(message).slice(0, 200);
    if (sent[key]) return;
    sent[key] = true;
    window.parent.postMessage({ type: "promobuilder:runtime-error", message: String(message).slice(0, 2000), stack: String(stack || "").slice(0, 4000) }, "__PLATFORM_ORIGIN__");
  }
  window.addEventListener("error", function (e) { report(e.message, e.error && e.error.stack); });
  window.addEventListener("unhandledrejection", function (e) { var r = e.reason || {}; report(r.message || r, r.stack); });
  // Errors caught by a React error boundary never reach "error": React 19 logs them with
  // console.error(error). Only Error objects count, not messages the app logs itself.
  var consoleError = console.error;
  console.error = function () {
    for (var i = 0; i < arguments.length; i++) {
      if (arguments[i] instanceof Error) { report(arguments[i].message, arguments[i].stack); break; }
    }
    return consoleError.apply(console, arguments);
  };
})();</script>`;

async function injectPreviewScripts(outDir, version) {
  const file = path.join(outDir, "index.html");
  const html = await readFile(file, "utf8");
  // First in <head>, so errors thrown while the app boots are caught too.
  const scripts = ERROR_REPORTER.replace("__PLATFORM_ORIGIN__", PLATFORM_ORIGIN) + `<script>${ELEMENT_PICKER.replace("__VERSION__", String(version))}</script>`;
  await writeFile(file, html.replace(/<head([^>]*)>/i, (match) => match + scripts));
}

// Injected into published builds only: counts the routes people open, for Mais → Análises, and
// makes an app installable in Chrome.
async function injectLiveScripts(outDir, kind) {
  const file = path.join(outDir, "index.html");
  const html = await readFile(file, "utf8");
  await writeFile(file, withInstallTags(html.replace(/<\/head>/i, (match) => `<script>${TRACKER}</script>` + match), kind));
}

// Both builds of a version share one BUILD_TIMEOUT_MS budget, so the platform's timeout still holds.
function viteBuild(workdir, outDir, env, deadline) {
  return run(
    path.join(TEMPLATE, "node_modules/.bin/vite"),
    ["build", "--config", PLATFORM_CONFIG, "--outDir", outDir, "--emptyOutDir"],
    { cwd: workdir, env: { BUILD_ROOT: workdir, ...env }, timeoutMs: deadline - Date.now(), budgetMs: BUILD_TIMEOUT_MS },
  );
}

async function exportCommit(project, sha, target) {
  const gitDir = path.join(WORKSPACES, project, ".git");
  const archive = await new Promise((resolve) => {
    const git = spawn("git", ["-c", "safe.directory=*", "--git-dir", gitDir, "archive", "--format=tar", sha]);
    const tar = spawn("tar", ["-x", "-C", target]);
    let errors = "";
    git.stderr.on("data", (chunk) => (errors += chunk));
    tar.stderr.on("data", (chunk) => (errors += chunk));
    git.stdout.pipe(tar.stdin);
    tar.on("close", (code) => resolve({ ok: code === 0 && errors === "", output: errors }));
  });
  if (!archive.ok) {
    throw new Error(`Could not export commit ${sha}: ${archive.output}`);
  }
}

async function disallowedPackages(directory, kind) {
  const manifest = JSON.parse(await readFile(path.join(directory, "package.json"), "utf8"));
  const requested = [
    ...Object.keys(manifest.dependencies ?? {}),
    ...Object.keys(manifest.devDependencies ?? {}),
  ];
  return requested.filter((name) => !allowedPackages[kind].has(name));
}

async function readAppConfig(directory) {
  const file = path.join(directory, APP_CONFIG.file);
  let info;
  try {
    // lstat: a committed symlink (to /dev/zero, another project...) must never be followed.
    info = await lstat(file);
  } catch (error) {
    return error?.code === "ENOENT" ? { contents: null } : { error: `Could not read ${APP_CONFIG.file}: ${error?.message ?? error}` };
  }
  if (!info.isFile()) {
    return { error: `${APP_CONFIG.file} must be a regular file.` };
  }
  if (info.size > APP_CONFIG.maxBytes) {
    return { error: `${APP_CONFIG.file} is larger than ${APP_CONFIG.maxBytes} bytes.` };
  }
  return { contents: await readFile(file, "utf8") };
}

// Exports a commit into workdir and applies the platform's rules: allowed packages only, no
// build tool configs, stylesheets that load no project code, platform files replaced. Returns
// {kind, log} of the failure, or null when ready.
async function prepare(project, sha, kind, workdir) {
  await exportCommit(project, sha, workdir);

  const blocked = await disallowedPackages(workdir, kind);
  if (blocked.length > 0) {
    return { kind: "packages", log: `Packages not allowed in this platform: ${blocked.join(", ")}.` };
  }

  // Defense in depth: the pinned --config of every tool already ignores these files.
  for (const entry of await readdir(workdir)) {
    if (BUILD_CONFIG_PATTERN.test(entry)) {
      await rm(path.join(workdir, entry), { force: true });
    }
  }

  // Older projects lack the platform files, and edited copies are replaced.
  const kindFiles = (KIND_PLATFORM_FILES[kind] ?? []).map((file) => [file, kindTemplate(kind, file)]);
  for (const [file, source] of [...PLATFORM_FILES.map((file) => [file, path.join(TEMPLATE, file)]), ...kindFiles]) {
    await rm(path.join(workdir, file), { recursive: true, force: true });
    await mkdir(path.dirname(path.join(workdir, file)), { recursive: true });
    await cp(source, path.join(workdir, file), { recursive: true });
  }

  const css = await cssRefusal(workdir, allowedPackages[kind]);
  return css === null ? null : { kind: "code", log: css };
}

// Type check, tests and lint errors of a prepared workdir, for the build gate.
// Returns null when every step passed, else {kind, log}.
async function gate(workdir, only) {
  let result;
  try {
    const { archive, tooLarge } = await packForChecks(workdir);
    if (tooLarge) {
      return { kind: "code", log: tooLarge };
    }
    result = await askChecker(archive, { url: CHECKER_URL, deadline: Date.now() + CHECK_TIMEOUT_MS, only });
  } catch (error) {
    return { kind: "checker_unavailable", log: `Checks could not run: ${error?.message ?? error}` };
  }
  if (result.busy) {
    return { kind: "checker_unavailable", log: "Checks could not run: the checker stayed busy. Try the build again." };
  }
  return result.ok ? null : { kind: checksFailureKind(result.steps), log: checksFailureLog(result.steps) };
}

// Why a tool run failed: its own timeout, or the code it ran on.
const runFailure = (result, kind) => (result.timedOut ? "timeout" : kind);

async function build({ project, sha, kind, version, checks }) {
  const workdir = await mkdtemp(path.join(tmpdir(), "build-"));
  try {
    const refused = await prepare(project, sha, kind, workdir);
    if (refused) {
      return buildFailure(refused.kind, refused.log);
    }

    const appConfig = await readAppConfig(workdir);
    if (appConfig.error) {
      return buildFailure("code", appConfig.error);
    }

    const db = await readDbFiles(workdir);
    if (db.error) {
      return buildFailure("code", db.error);
    }

    const emails = await readEmailFiles(workdir);
    if (emails.error) {
      return buildFailure("code", emails.error);
    }

    const routines = await readRoutineFiles(workdir);
    if (routines.error) {
      return buildFailure("code", routines.error);
    }

    const files = {
      appConfig: appConfig.contents,
      db: db.files,
      emails: emails.files,
      routines: routines.files,
      dataSources: await readDataSources(workdir, (file) => isPlatformPath(file, kind)),
    };

    // In the checker, on their own CHECK_TIMEOUT_MS budget: type check, tests and lint errors of
    // projects from the vitest template, the type check alone of the others. Never tsc here: it
    // follows imports into other projects' workspaces and prints what it read in type errors.
    const failed = await gate(workdir, checks ? null : "typecheck");
    if (failed) {
      return buildFailure(failed.kind, failed.log.slice(-MAX_LOG_CHARS), files);
    }

    await symlink(path.join(TEMPLATE, "node_modules"), path.join(workdir, "node_modules"), "dir");

    const previewDir = path.join(BUILDS, buildDir("preview", project, version));
    const liveDir = path.join(BUILDS, buildDir("live", project, version));
    await mkdir(path.dirname(liveDir), { recursive: true });

    // Preview build and published build share one BUILD_TIMEOUT_MS budget.
    const deadline = Date.now() + BUILD_TIMEOUT_MS;

    const preview = await viteBuild(workdir, previewDir, { PB_VISUAL_EDITS: "1", PB_PROJECT_KIND: kind }, deadline);
    if (!preview.ok) {
      return buildFailure(runFailure(preview, "code"), preview.output.slice(-MAX_LOG_CHARS), files);
    }
    await injectPreviewScripts(previewDir, version);

    // Same code without the preview-only marks and scripts, plus the visits tracker: what a publish of this version serves.
    const live = await viteBuild(workdir, liveDir, {}, deadline);
    if (!live.ok) {
      const log = `${preview.output}\nPublished build failed:\n${live.output}`;
      return buildFailure(runFailure(live, "code"), log.slice(-MAX_LOG_CHARS), files);
    }
    await injectLiveScripts(liveDir, kind);

    return { ok: true, failure: null, log: preview.output.slice(-MAX_LOG_CHARS), ...files };
  } finally {
    await rm(workdir, { recursive: true, force: true });
  }
}

// Type check, tests and lint of a commit, run by the isolated checker: the builder sees every
// project's files, so it never executes project code itself.
async function check({ project, sha, kind }) {
  const workdir = await mkdtemp(path.join(tmpdir(), "check-"));
  try {
    const refused = await prepare(project, sha, kind, workdir);
    if (refused) {
      return { ok: false, steps: [{ name: refused.kind, ok: false, output: refused.log }] };
    }

    const { archive, tooLarge } = await packForChecks(workdir);
    if (tooLarge) {
      return { ok: false, steps: [{ name: "size", ok: false, output: tooLarge }] };
    }

    // The agent waits for its answer, so a busy checker is reported at once (no retries).
    return await askChecker(archive, { url: CHECKER_URL, deadline: Date.now() + CHECK_TIMEOUT_MS, waitWhenBusy: false });
  } finally {
    await rm(workdir, { recursive: true, force: true });
  }
}

function visualEdit(url, payload) {
  const { source, line, column, field, text, className } = payload ?? {};
  // A deck field ("slides.3.title" of src/deck.ts) or a JSX element's position.
  const isField = typeof field === "string";
  if (typeof source !== "string" || (!isField && (!Number.isInteger(line) || line < 1 || !Number.isInteger(column) || column < 0))) {
    return [422, { ok: false, reason: "invalid", message: "Invalid visual edit request." }];
  }
  if ((text !== undefined && typeof text !== "string") || (className !== undefined && typeof className !== "string")) {
    return [422, { ok: false, reason: "invalid", message: "Text and classes must be strings." }];
  }
  try {
    if (isField) {
      return url === "/visual/inspect"
        ? [200, { ok: true, element: inspectDeckField(source, field) }]
        : [200, { ok: true, source: applyDeckField(source, field, text) }];
    }
    return url === "/visual/inspect"
      ? [200, { ok: true, element: inspectElement(source, line, column) }]
      : [200, { ok: true, source: applyVisualEdit(source, line, column, { text, className }) }];
  } catch (error) {
    const refusal = visualRefusal(error);
    // Anything else is a bug of the builder, not an element it cannot edit: the platform reports
    // it as unavailable.
    return refusal ? [200, refusal] : [500, { ok: false, error: String(error?.message ?? error) }];
  }
}

function respond(response, status, body) {
  response.writeHead(status, { "content-type": "application/json" });
  response.end(JSON.stringify(body));
}

createServer(async (request, response) => {
  if (request.method === "GET" && request.url === "/health") {
    return respond(response, 200, { ok: true });
  }
  const isVisual = request.url === "/visual/inspect" || request.url === "/visual/apply";
  if (!authorized(request)) {
    request.resume();
    return respond(response, 401, { ok: false, log: "Unauthorized." });
  }
  const isCheck = request.url === "/check";
  if (request.method !== "POST" || (request.url !== "/build" && !isVisual && !isCheck)) {
    return respond(response, 404, { ok: false, log: "Not found." });
  }
  if (isVisual && visualRunning >= MAX_VISUAL_CONCURRENCY) {
    return respond(response, 429, { ok: false, reason: "busy", message: "Too many visual edits at once." });
  }

  const limit = isVisual ? MAX_VISUAL_BODY : MAX_BUILD_BODY;
  let body = "";
  for await (const chunk of request) {
    body += chunk;
    if (body.length > limit) {
      return respond(response, 413, { ok: false, log: "Payload too large." });
    }
  }

  let payload;
  try {
    payload = JSON.parse(body);
  } catch {
    return respond(response, 422, { ok: false, log: "Invalid JSON." });
  }

  if (isVisual) {
    visualRunning++;
    try {
      return respond(response, ...visualEdit(request.url, payload));
    } finally {
      visualRunning--;
    }
  }

  const { project, sha, version, checks = false, kind } = payload ?? {};
  if (!PROJECT_KINDS.includes(kind)) {
    return respond(response, 422, { ok: false, log: "Invalid project kind.", error: "Invalid project kind." });
  }
  if (isCheck) {
    if (!ID_PATTERN.test(project ?? "") || !SHA_PATTERN.test(sha ?? "")) {
      return respond(response, 422, { ok: false, error: "Invalid check request." });
    }
    try {
      const result = await check({ project, sha, kind });
      return respond(response, result.busy ? 429 : 200, result);
    } catch (error) {
      return respond(response, 502, { ok: false, error: String(error?.message ?? error) });
    }
  }

  if (!ID_PATTERN.test(project ?? "") || !SHA_PATTERN.test(sha ?? "") || !Number.isInteger(version) || version < 1 || typeof checks !== "boolean") {
    return respond(response, 422, { ok: false, log: "Invalid build request." });
  }

  if (running.has(project)) {
    return respond(response, 409, { ok: false, log: "A build is already running for this project." });
  }

  running.add(project);
  try {
    respond(response, 200, await build({ project, sha, kind, version, checks }));
  } catch (error) {
    // Export, disk or permission failures: nothing in the project's code to repair.
    respond(response, 200, buildFailure("internal", String(error?.message ?? error)));
  } finally {
    running.delete(project);
  }
}).listen(PORT, () => {
  console.log(`builder listening on ${PORT}`);
});
