// Runs anywhere with tar: node --test checks/gate.test.mjs
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { mkdir, mkdtemp, rm, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { test } from "node:test";
import { CHECKER } from "../contract.mjs";
import { askChecker, checksFailureLog, packForChecks } from "./gate.mjs";

const json = (status, body) => new Response(JSON.stringify(body), { status, headers: { "content-type": "application/json" } });

test("the failure log names each failed step and keeps its output, passing steps left out", () => {
  const log = checksFailureLog([
    { name: "typecheck", ok: true, output: "" },
    { name: "tests", ok: false, output: "FAIL src/lib/total.test.ts > soma os itens" },
    { name: "lint", ok: false, output: "src/App.tsx:3:7: no-unused-vars" },
  ]);

  assert.match(log, /^Checks failed \(tests, lint\)\./);
  assert.match(log, /Tests failed \(vitest\):\nFAIL src\/lib\/total\.test\.ts > soma os itens/);
  assert.match(log, /Lint errors \(oxlint\):\nsrc\/App\.tsx:3:7: no-unused-vars/);
  assert.doesNotMatch(log, /typecheck|Type check/);
});

test("a failed type check keeps the tsc heading once", () => {
  const log = checksFailureLog([{ name: "typecheck", ok: false, output: "Type check failed (tsc):\nsrc/a.ts(1,7): error TS2322" }]);

  assert.match(log, /Type check failed \(tsc\):\nsrc\/a\.ts\(1,7\): error TS2322/);
});

test("asks the checker for the type check alone", async () => {
  const calls = [];
  const fetch = async (url) => {
    calls.push(url);
    return json(200, { ok: true, steps: [{ name: "typecheck", ok: true, output: "" }] });
  };

  await askChecker(Buffer.from("tar"), { url: "http://checker", deadline: Date.now() + 5_000, only: "typecheck", fetch });

  assert.deepEqual(calls, ["http://checker/check?only=typecheck"]);
});

test("sends the archive to the checker and returns its steps", async () => {
  const calls = [];
  const fetch = async (url, init) => {
    calls.push({ url, init });
    return json(200, { ok: false, steps: [{ name: "tests", ok: false, output: "boom" }] });
  };

  const result = await askChecker(Buffer.from("tar"), { url: "http://checker", deadline: Date.now() + 5_000, fetch });

  assert.deepEqual(result, { ok: false, steps: [{ name: "tests", ok: false, output: "boom" }] });
  assert.equal(calls[0].url, "http://checker/check");
  assert.equal(calls[0].init.headers["content-type"], "application/x-tar");
});

test("waits while the checker is busy with another project", async () => {
  let calls = 0;
  const fetch = async () => (++calls < 3 ? json(429, { ok: false }) : json(200, { ok: true, steps: [] }));

  const result = await askChecker(Buffer.from("tar"), { url: "http://checker", deadline: Date.now() + 5_000, fetch, retryMs: 1 });

  assert.equal(result.ok, true);
  assert.equal(calls, 3);
});

test("gives up when the checker stays busy past the deadline", async () => {
  const fetch = async () => json(429, { ok: false });

  const result = await askChecker(Buffer.from("tar"), { url: "http://checker", deadline: Date.now() + 20, fetch, retryMs: 5 });

  assert.equal(result.ok, false);
  assert.equal(result.busy, true);
});

test("answers busy at once when asked not to wait", async () => {
  let calls = 0;
  const fetch = async () => (++calls, json(429, { ok: false }));

  const result = await askChecker(Buffer.from("tar"), { url: "http://checker", deadline: Date.now() + 5_000, fetch, waitWhenBusy: false });

  assert.equal(result.busy, true);
  assert.equal(calls, 1);
});

test("throws when the checker fails, so the build reports an infrastructure error", async () => {
  const fetch = async () => json(500, { ok: false, error: "disk full" });

  await assert.rejects(askChecker(Buffer.from("tar"), { url: "http://checker", deadline: Date.now() + 5_000, fetch }), /disk full/);
});

async function withWorkdir(files, callback) {
  const workdir = await mkdtemp(path.join(tmpdir(), "pack-"));
  try {
    for (const [file, contents] of Object.entries(files)) {
      await mkdir(path.join(workdir, path.dirname(file)), { recursive: true });
      await writeFile(path.join(workdir, file), contents);
    }
    await callback(workdir);
  } finally {
    await rm(workdir, { recursive: true, force: true });
  }
}

test("packs the code for the checker, leaving out node_modules, public/ and db/, which the checks never read", async () => {
  const files = { "src/App.tsx": "x", "src/public/kept.ts": "x", "node_modules/x/index.js": "x", "public/images/logo.png": "x", "db/migrations/001_seed.sql": "x" };

  await withWorkdir(files, async (workdir) => {
    const { archive, tooLarge } = await packForChecks(workdir);

    assert.equal(tooLarge, undefined);
    const packed = execFileSync("tar", ["-t"], { input: archive }).toString().split("\n").filter((entry) => entry !== "" && !entry.endsWith("/"));
    assert.deepEqual(packed.sort(), ["./src/App.tsx", "./src/public/kept.ts"]);
  });
});

test("refuses code larger than the checker accepts instead of sending it to be cut off", async () => {
  await withWorkdir({ "src/huge.ts": Buffer.alloc(CHECKER.maxArchiveBytes + 1) }, async (workdir) => {
    const { archive, tooLarge } = await packForChecks(workdir);

    assert.equal(archive, undefined);
    assert.match(tooLarge, /larger than the checks accept/);
  });
});
