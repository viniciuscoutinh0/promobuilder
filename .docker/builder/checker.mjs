// Checker for generated React projects (docs/design.md, 8e). Runs their type check, tests and lint.
// Tests execute untrusted project code, so this runs in its own container: no volumes, no
// secrets, only the internal network, read-only root file system. The builder sends the
// project's files as a tar in POST /check; nothing outlives the request.
import { spawn } from "node:child_process";
import { mkdtemp, readdir, rm, symlink } from "node:fs/promises";
import { createServer } from "node:http";
import { tmpdir } from "node:os";
import path from "node:path";
import { runChecks } from "./checks/run-checks.mjs";
import { CHECKER, TIMEOUTS } from "./contract.mjs";

const PORT = Number(process.env.PORT ?? 8080);
const TEMPLATE = process.env.TEMPLATE_PATH ?? "/template";
const CHECK_TIMEOUT_MS = TIMEOUTS.checkerMs;

// One project at a time: tests are CPU-heavy and share the container.
let busy = false;

// A test can start a process outside its process group (detached), which then outlives the check
// and reads or changes the next projects in /tmp. Between checks nothing but this server should
// run: kill(-1) signals every process of this user except this one and PID 1 (tini, init: true in
// compose.yaml), then /tmp is emptied, so whatever a test left there goes too.
async function sweep() {
  try {
    process.kill(-1, "SIGKILL");
  } catch {
    // Nothing else running.
  }
  const entries = await readdir(tmpdir()).catch(() => []);
  await Promise.all(entries.map((entry) => rm(path.join(tmpdir(), entry), { recursive: true, force: true })));
}

function respond(response, status, body) {
  response.writeHead(status, { "content-type": "application/json" });
  response.end(JSON.stringify(body));
}

function extract(request, target) {
  return new Promise((resolve) => {
    const tar = spawn("tar", ["-x", "--no-same-owner", "--no-same-permissions", "-C", target]);
    let received = 0;
    let errors = "";
    let tooLarge = false;
    tar.stderr.on("data", (chunk) => (errors += chunk));
    request.on("data", (chunk) => {
      received += chunk.length;
      if (received > CHECKER.maxArchiveBytes) {
        tooLarge = true;
        request.destroy();
        tar.kill("SIGKILL");
      }
    });
    request.pipe(tar.stdin);
    tar.on("close", (code) => resolve({ ok: code === 0 && !tooLarge, error: tooLarge ? "Project too large." : errors }));
  });
}

createServer(async (request, response) => {
  if (request.method === "GET" && request.url === "/health") {
    return respond(response, 200, { ok: true });
  }
  const url = new URL(request.url, "http://checker");
  const only = url.searchParams.get("only");
  if (request.method !== "POST" || url.pathname !== "/check" || ![null, "typecheck"].includes(only)) {
    return respond(response, 404, { ok: false, error: "Not found." });
  }
  if (busy) {
    request.resume();
    return respond(response, 429, { ok: false, error: "Another project is being checked." });
  }

  busy = true;
  const workdir = await mkdtemp(path.join(tmpdir(), "check-"));
  try {
    const extracted = await extract(request, workdir);
    if (!extracted.ok) {
      return respond(response, 422, { ok: false, error: `Could not read the project: ${extracted.error}`.trim() });
    }
    await rm(path.join(workdir, "node_modules"), { recursive: true, force: true });
    await symlink(path.join(TEMPLATE, "node_modules"), path.join(workdir, "node_modules"), "dir");

    respond(response, 200, await runChecks(workdir, { template: TEMPLATE, deadline: Date.now() + CHECK_TIMEOUT_MS, only }));
  } catch (error) {
    respond(response, 500, { ok: false, error: String(error?.message ?? error) });
  } finally {
    await sweep();
    busy = false;
  }
}).listen(PORT, () => {
  console.log(`checker listening on ${PORT}`);
});
