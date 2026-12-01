// Pure logic, runs anywhere: node --test checks/gate.test.mjs
import assert from "node:assert/strict";
import { test } from "node:test";
import { askChecker, checksFailureLog } from "./gate.mjs";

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

test("a failed type check keeps the tsc wording the eval stats look for", () => {
  const log = checksFailureLog([{ name: "typecheck", ok: false, output: "Type check failed (tsc):\nsrc/a.ts(1,7): error TS2322" }]);

  assert.match(log, /Type check failed \(tsc\):\nsrc\/a\.ts\(1,7\): error TS2322/);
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
