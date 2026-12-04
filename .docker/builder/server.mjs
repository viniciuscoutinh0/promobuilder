// Build agent for generated React projects.
// Receives POST /build {project, sha, version, checks, dbLimits}, exports the commit from the project's Git
// repository, type checks it with tsc (with checks: type check, tests and lint errors in the
// isolated checker container), runs "vite build" against the shared template node_modules
// and writes two outputs: the preview to /builds/{project}/{version} (Visual Edits marks, error
// reporter, element picker) and the published app to /builds/{project}/live/{version} (none of those).
// POST /check runs the type check, tests and lint of a commit in the isolated checker container.
// POST /visual/inspect and /visual/apply read and change one JSX element of a file sent in the
// body (Visual Edits); they touch no file. Holds no secrets and has no database access.
import { spawn } from "node:child_process";
import { timingSafeEqual } from "node:crypto";
import { copyFile, lstat, mkdtemp, mkdir, readdir, readFile, rm, symlink, writeFile } from "node:fs/promises";
import { createServer } from "node:http";
import { tmpdir } from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { askChecker, checksFailureKind, checksFailureLog } from "./checks/gate.mjs";
import { run } from "./checks/run.mjs";
import { typecheck } from "./checks/typecheck.mjs";
import { BUILD_CONFIG_PATTERN, buildFailure, ID_PATTERN, PLATFORM_FILES, visualRefusal } from "./contract.mjs";
import { apply as applyVisualEdit, inspect as inspectElement } from "./visual/edit.mjs";

const PORT = Number(process.env.PORT ?? 8080);
const WORKSPACES = process.env.WORKSPACES_PATH ?? "/workspaces";
const BUILDS = process.env.BUILDS_PATH ?? "/builds";
const TEMPLATE = process.env.TEMPLATE_PATH ?? "/template";
const BUILD_TIMEOUT_MS = Number(process.env.BUILD_TIMEOUT_MS ?? 120_000);
const MAX_LOG_CHARS = 20_000;
// Data access rules of the app, validated by the platform after the build.
const APP_CONFIG = "app.config.json";
const MAX_APP_CONFIG_BYTES = 64_000;
// Database files of the app (migrations and queries), validated and applied by the platform,
// which also sends their limits with each build (config promobuilder.app_databases).
const DB_DIRS = { migrations: "db/migrations", queries: "db/queries" };
const PLATFORM_CONFIG = path.join(TEMPLATE, "vite.platform.config.mjs");
// Where preview errors are posted: the PromoBuilder page embedding the preview.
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
const CHECK_TIMEOUT_MS = Number(process.env.CHECK_TIMEOUT_MS ?? 100_000);
// A source file (capped by the platform at promobuilder.max_file_bytes) plus the edit, JSON-escaped.
const MAX_VISUAL_BODY = 600_000;
// Parsing and printing run on this process's event loop: few at a time, so builds keep going.
const MAX_VISUAL_CONCURRENCY = 2;
let visualRunning = 0;
const ELEMENT_PICKER = (await readFile(path.join(path.dirname(fileURLToPath(import.meta.url)), "visual/selector.js"), "utf8"))
  .replace("__PLATFORM_ORIGIN__", PLATFORM_ORIGIN);

const SHA_PATTERN = /^[0-9a-f]{40}$/;

const templatePackage = JSON.parse(await readFile(path.join(TEMPLATE, "package.json"), "utf8"));
const allowedPackages = new Set([
  ...Object.keys(templatePackage.dependencies ?? {}),
  ...Object.keys(templatePackage.devDependencies ?? {}),
]);

const running = new Set();

// Injected into preview builds only: forwards uncaught errors to the PromoBuilder page that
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

async function disallowedPackages(directory) {
  const manifest = JSON.parse(await readFile(path.join(directory, "package.json"), "utf8"));
  const requested = [
    ...Object.keys(manifest.dependencies ?? {}),
    ...Object.keys(manifest.devDependencies ?? {}),
  ];
  return requested.filter((name) => !allowedPackages.has(name));
}

async function readAppConfig(directory) {
  const file = path.join(directory, APP_CONFIG);
  let info;
  try {
    // lstat: a committed symlink (to /dev/zero, another project...) must never be followed.
    info = await lstat(file);
  } catch (error) {
    return error?.code === "ENOENT" ? { contents: null } : { error: `Could not read ${APP_CONFIG}: ${error?.message ?? error}` };
  }
  if (!info.isFile()) {
    return { error: `${APP_CONFIG} must be a regular file.` };
  }
  if (info.size > MAX_APP_CONFIG_BYTES) {
    return { error: `${APP_CONFIG} is larger than ${MAX_APP_CONFIG_BYTES} bytes.` };
  }
  return { contents: await readFile(file, "utf8") };
}

// The .sql files of db/migrations and db/queries, as {migrations: {name: sql}, queries: {name: sql}}.
async function readDbFiles(directory, { maxFiles, maxFileBytes }) {
  const files = {};
  for (const [kind, relative] of Object.entries(DB_DIRS)) {
    files[kind] = {};
    const dir = path.join(directory, relative);
    let info;
    try {
      info = await lstat(dir);
    } catch (error) {
      if (error?.code === "ENOENT") continue;
      return { error: `Could not read ${relative}: ${error?.message ?? error}` };
    }
    if (!info.isDirectory()) {
      return { error: `${relative} must be a directory.` };
    }
    const names = (await readdir(dir)).filter((name) => name.endsWith(".sql")).sort();
    if (names.length > maxFiles) {
      return { error: `${relative} has more than ${maxFiles} files.` };
    }
    for (const name of names) {
      // lstat: a committed symlink must never be followed.
      const file = await lstat(path.join(dir, name));
      if (!file.isFile()) {
        return { error: `${relative}/${name} must be a regular file.` };
      }
      if (file.size > maxFileBytes) {
        return { error: `${relative}/${name} is larger than ${maxFileBytes} bytes.` };
      }
      files[kind][name] = await readFile(path.join(dir, name), "utf8");
    }
  }
  return { files };
}

// Exports a commit into workdir and applies the platform's rules: allowed packages only, no
// build tool configs, platform files replaced. Returns an error message, or null when ready.
async function prepare(project, sha, workdir) {
  await exportCommit(project, sha, workdir);

  const blocked = await disallowedPackages(workdir);
  if (blocked.length > 0) {
    return `Packages not allowed in this platform: ${blocked.join(", ")}.`;
  }

  // Defense in depth: the pinned --config of every tool already ignores these files.
  for (const entry of await readdir(workdir)) {
    if (BUILD_CONFIG_PATTERN.test(entry)) {
      await rm(path.join(workdir, entry), { force: true });
    }
  }

  // Platform files (SDK, its test fake, test types) always come from the platform: older
  // projects lack them, edited copies are replaced.
  for (const file of PLATFORM_FILES) {
    await mkdir(path.join(workdir, file, ".."), { recursive: true });
    await rm(path.join(workdir, file), { force: true });
    await copyFile(path.join(TEMPLATE, file), path.join(workdir, file));
  }

  return null;
}

// The project in workdir as a tar for the checker, without the linked node_modules.
function pack(workdir) {
  return new Promise((resolve, reject) => {
    const tar = spawn("tar", ["-c", "-C", workdir, "--exclude=./node_modules", "."]);
    const chunks = [];
    tar.stdout.on("data", (chunk) => chunks.push(chunk));
    tar.on("error", reject);
    tar.on("close", (code) => (code === 0 ? resolve(Buffer.concat(chunks)) : reject(new Error("Could not pack the project."))));
  });
}

// Type check, tests and lint errors of a prepared workdir, for the build gate.
// Returns null when every step passed, else {kind, log}.
async function gate(workdir) {
  let result;
  try {
    result = await askChecker(await pack(workdir), { url: CHECKER_URL, deadline: Date.now() + CHECK_TIMEOUT_MS });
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

async function build({ project, sha, version, checks, dbLimits }) {
  const workdir = await mkdtemp(path.join(tmpdir(), "build-"));
  try {
    const refused = await prepare(project, sha, workdir);
    if (refused) {
      return buildFailure("packages", refused);
    }

    const appConfig = await readAppConfig(workdir);
    if (appConfig.error) {
      return buildFailure("code", appConfig.error);
    }

    const db = await readDbFiles(workdir, dbLimits);
    if (db.error) {
      return buildFailure("code", db.error);
    }

    const files = { appConfig: appConfig.contents, db: db.files };

    // Projects from the vitest template: type check, tests and lint errors in the checker, on
    // their own CHECK_TIMEOUT_MS budget. The others: the type check alone, run here.
    if (checks) {
      const failed = await gate(workdir);
      if (failed) {
        return buildFailure(failed.kind, failed.log.slice(-MAX_LOG_CHARS), files);
      }
    }

    await symlink(path.join(TEMPLATE, "node_modules"), path.join(workdir, "node_modules"), "dir");

    const previewDir = path.join(BUILDS, project, String(version));
    const liveDir = path.join(BUILDS, project, "live", String(version));
    await mkdir(path.dirname(liveDir), { recursive: true });

    // Type check, preview build and published build share one BUILD_TIMEOUT_MS budget.
    const deadline = Date.now() + BUILD_TIMEOUT_MS;
    const types = checks
      ? { ok: true, output: "" }
      : await typecheck(workdir, { tsc: path.join(TEMPLATE, "node_modules/.bin/tsc"), deadline, budgetMs: BUILD_TIMEOUT_MS });
    if (!types.ok) {
      return buildFailure(runFailure(types, "typecheck"), types.output.slice(-MAX_LOG_CHARS), files);
    }

    const preview = await viteBuild(workdir, previewDir, { PB_VISUAL_EDITS: "1" }, deadline);
    if (!preview.ok) {
      return buildFailure(runFailure(preview, "code"), preview.output.slice(-MAX_LOG_CHARS), files);
    }
    await injectPreviewScripts(previewDir, version);

    // Same code without the preview-only marks and scripts: what a publish of this version serves.
    const live = await viteBuild(workdir, liveDir, {}, deadline);
    if (!live.ok) {
      const log = `${types.output}${preview.output}\nPublished build failed:\n${live.output}`;
      return buildFailure(runFailure(live, "code"), log.slice(-MAX_LOG_CHARS), files);
    }

    return { ok: true, failure: null, log: (types.output + preview.output).slice(-MAX_LOG_CHARS), ...files };
  } finally {
    await rm(workdir, { recursive: true, force: true });
  }
}

// Type check, tests and lint of a commit, run by the isolated checker: the builder sees every
// project's files, so it never executes project code itself.
async function check({ project, sha }) {
  const workdir = await mkdtemp(path.join(tmpdir(), "check-"));
  try {
    const refused = await prepare(project, sha, workdir);
    if (refused) {
      return { ok: false, steps: [{ name: "packages", ok: false, output: refused }] };
    }

    // The agent waits for its answer, so a busy checker is reported at once (no retries).
    return await askChecker(await pack(workdir), { url: CHECKER_URL, deadline: Date.now() + CHECK_TIMEOUT_MS, waitWhenBusy: false });
  } finally {
    await rm(workdir, { recursive: true, force: true });
  }
}

function visualEdit(url, payload) {
  const { source, line, column, text, className } = payload ?? {};
  if (typeof source !== "string" || !Number.isInteger(line) || line < 1 || !Number.isInteger(column) || column < 0) {
    return [422, { ok: false, reason: "invalid", message: "Invalid visual edit request." }];
  }
  if ((text !== undefined && typeof text !== "string") || (className !== undefined && typeof className !== "string")) {
    return [422, { ok: false, reason: "invalid", message: "Text and classes must be strings." }];
  }
  try {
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

  const { project, sha, version, checks = false, dbLimits } = payload ?? {};
  if (isCheck) {
    if (!ID_PATTERN.test(project ?? "") || !SHA_PATTERN.test(sha ?? "")) {
      return respond(response, 422, { ok: false, error: "Invalid check request." });
    }
    try {
      const result = await check({ project, sha });
      return respond(response, result.busy ? 429 : 200, result);
    } catch (error) {
      return respond(response, 502, { ok: false, error: String(error?.message ?? error) });
    }
  }

  const validLimits = Number.isInteger(dbLimits?.maxFiles) && dbLimits.maxFiles > 0 && Number.isInteger(dbLimits?.maxFileBytes) && dbLimits.maxFileBytes > 0;
  if (!ID_PATTERN.test(project ?? "") || !SHA_PATTERN.test(sha ?? "") || !Number.isInteger(version) || version < 1 || typeof checks !== "boolean" || !validLimits) {
    return respond(response, 422, { ok: false, log: "Invalid build request." });
  }

  if (running.has(project)) {
    return respond(response, 409, { ok: false, log: "A build is already running for this project." });
  }

  running.add(project);
  try {
    respond(response, 200, await build({ project, sha, version, checks, dbLimits }));
  } catch (error) {
    // Export, disk or permission failures: nothing in the project's code to repair.
    respond(response, 200, buildFailure("internal", String(error?.message ?? error)));
  } finally {
    running.delete(project);
  }
}).listen(PORT, () => {
  console.log(`builder listening on ${PORT}`);
});
