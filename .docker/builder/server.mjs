// Build agent for generated React projects.
// Receives POST /build {project, sha, version}, exports the commit from the project's Git
// repository, runs "vite build" against the shared template node_modules and writes the
// output to /builds/{project}/{version}. Holds no secrets and has no database access.
import { spawn } from "node:child_process";
import { copyFile, lstat, mkdtemp, mkdir, readdir, readFile, rm, symlink, writeFile } from "node:fs/promises";
import { createServer } from "node:http";
import { tmpdir } from "node:os";
import path from "node:path";

const PORT = Number(process.env.PORT ?? 8080);
const WORKSPACES = process.env.WORKSPACES_PATH ?? "/workspaces";
const BUILDS = process.env.BUILDS_PATH ?? "/builds";
const TEMPLATE = process.env.TEMPLATE_PATH ?? "/template";
const BUILD_TIMEOUT_MS = Number(process.env.BUILD_TIMEOUT_MS ?? 120_000);
const MAX_LOG_CHARS = 20_000;
// Data access rules of the app, validated by the platform after the build.
const APP_CONFIG = "app.config.json";
const MAX_APP_CONFIG_BYTES = 64_000;
const SDK_FILE = "src/lib/promobuilder.ts";
const PLATFORM_CONFIG = path.join(TEMPLATE, "vite.platform.config.mjs");
// Where preview errors are posted: the PromoBuilder page embedding the preview.
const PLATFORM_ORIGIN = (() => {
  try {
    return new URL(process.env.PLATFORM_ORIGIN ?? "").origin;
  } catch {
    return "*";
  }
})();
// Root-level files a build tool would load and execute; removed from every export.
const BUILD_CONFIG_PATTERN = /^(?:(?:vite|vitest|postcss|tailwind|babel|rollup|rolldown|esbuild)\.config\.[a-z]+|\.babelrc(?:\.[a-z]+)?|\.postcssrc(?:\.[a-z]+)?)$/i;

const ID_PATTERN = /^[0-9a-z]{26}$/;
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
})();</script>`;

async function injectErrorReporter(outDir) {
  const file = path.join(outDir, "index.html");
  const html = await readFile(file, "utf8");
  // First in <head>, so errors thrown while the app boots are caught too.
  const script = ERROR_REPORTER.replace("__PLATFORM_ORIGIN__", PLATFORM_ORIGIN);
  await writeFile(file, html.replace(/<head([^>]*)>/i, (match) => match + script));
}

function run(command, args, options = {}) {
  return new Promise((resolve) => {
    const child = spawn(command, args, { ...options, env: { PATH: process.env.PATH, NODE_ENV: "production", ...options.env } });
    let output = "";
    const append = (chunk) => {
      output += chunk.toString();
    };
    child.stdout?.on("data", append);
    child.stderr?.on("data", append);
    const timer = setTimeout(() => {
      output += `\nBuild timed out after ${BUILD_TIMEOUT_MS / 1000}s.`;
      child.kill("SIGKILL");
    }, BUILD_TIMEOUT_MS);
    child.on("close", (code) => {
      clearTimeout(timer);
      resolve({ ok: code === 0, output });
    });
    if (options.input !== undefined) {
      child.stdin.end(options.input);
    }
  });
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

async function build({ project, sha, version }) {
  const workdir = await mkdtemp(path.join(tmpdir(), "build-"));
  try {
    await exportCommit(project, sha, workdir);

    const blocked = await disallowedPackages(workdir);
    if (blocked.length > 0) {
      return { ok: false, log: `Packages not allowed in this platform: ${blocked.join(", ")}.` };
    }

    // Defense in depth: the pinned --config below already ignores these files.
    for (const entry of await readdir(workdir)) {
      if (BUILD_CONFIG_PATTERN.test(entry)) {
        await rm(path.join(workdir, entry), { force: true });
      }
    }

    // The SDK always comes from the platform: older projects lack it, edited copies are replaced.
    await mkdir(path.join(workdir, SDK_FILE, ".."), { recursive: true });
    await rm(path.join(workdir, SDK_FILE), { force: true });
    await copyFile(path.join(TEMPLATE, SDK_FILE), path.join(workdir, SDK_FILE));

    const appConfig = await readAppConfig(workdir);
    if (appConfig.error) {
      return { ok: false, log: appConfig.error };
    }

    await symlink(path.join(TEMPLATE, "node_modules"), path.join(workdir, "node_modules"), "dir");

    const outDir = path.join(BUILDS, project, String(version));
    await mkdir(path.dirname(outDir), { recursive: true });

    const result = await run(
      path.join(TEMPLATE, "node_modules/.bin/vite"),
      ["build", "--config", PLATFORM_CONFIG, "--outDir", outDir, "--emptyOutDir"],
      { cwd: workdir, env: { BUILD_ROOT: workdir } },
    );

    if (result.ok) {
      await injectErrorReporter(outDir);
    }

    return { ok: result.ok, log: result.output.slice(-MAX_LOG_CHARS), appConfig: appConfig.contents };
  } finally {
    await rm(workdir, { recursive: true, force: true });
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
  if (request.method !== "POST" || request.url !== "/build") {
    return respond(response, 404, { ok: false, log: "Not found." });
  }

  let body = "";
  for await (const chunk of request) {
    body += chunk;
    if (body.length > 10_000) {
      return respond(response, 413, { ok: false, log: "Payload too large." });
    }
  }

  let payload;
  try {
    payload = JSON.parse(body);
  } catch {
    return respond(response, 422, { ok: false, log: "Invalid JSON." });
  }

  const { project, sha, version } = payload ?? {};
  if (!ID_PATTERN.test(project ?? "") || !SHA_PATTERN.test(sha ?? "") || !Number.isInteger(version) || version < 1) {
    return respond(response, 422, { ok: false, log: "Invalid build request." });
  }

  if (running.has(project)) {
    return respond(response, 409, { ok: false, log: "A build is already running for this project." });
  }

  running.add(project);
  try {
    respond(response, 200, await build({ project, sha, version }));
  } catch (error) {
    respond(response, 200, { ok: false, log: String(error?.message ?? error) });
  } finally {
    running.delete(project);
  }
}).listen(PORT, () => {
  console.log(`builder listening on ${PORT}`);
});
