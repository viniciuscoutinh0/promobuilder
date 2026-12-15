import assert from "node:assert/strict";
import { test } from "node:test";
import { contract } from "./contract.mjs";
import { parseJob, parseShot } from "./job.mjs";

const token = "t".repeat(64);
const view = `http://vendas.apps.promofarma.int:8081/?${contract.export.query}`;

test("takes the export view of a deck with a token, a format and a time limit", () => {
  assert.deepEqual(parseJob({ url: view, token, format: "pptx", timeoutMs: 100_000 }), { url: view, token, format: "pptx", timeoutMs: 100_000 });
});

test("refuses other addresses, schemes, formats, tokens and time limits", () => {
  const job = { url: view, token, format: "pdf", timeoutMs: 100_000 };
  for (const body of [
    { ...job, url: "http://vendas.apps.promofarma.int:8081/" },
    { ...job, url: `file:///etc/passwd?${contract.export.query}` },
    { ...job, url: `http://user:pass@vendas.apps.promofarma.int/?${contract.export.query}` },
    { ...job, format: "docx" },
    { ...job, format: "toString" },
    { ...job, token: "short" },
    { ...job, timeoutMs: undefined },
    { ...job, timeoutMs: 0 },
    { ...job, timeoutMs: "100000" },
    null,
  ]) {
    assert.equal(parseJob(body), null);
  }
});

const preview = "http://01jx0000000000000000000000.preview.promofarma.int:8081/";

test("takes a preview address to photograph with a token and a time limit", () => {
  assert.deepEqual(parseShot({ url: preview, token, timeoutMs: 30_000 }), { url: preview, token, timeoutMs: 30_000 });
});

test("refuses a photo of other schemes, credentials, tokens and time limits", () => {
  const job = { url: preview, token, timeoutMs: 30_000 };
  for (const body of [
    { ...job, url: "file:///etc/passwd" },
    { ...job, url: "http://user:pass@01jx0000000000000000000000.preview.promofarma.int/" },
    { ...job, url: "not a url" },
    { ...job, token: "short" },
    { ...job, timeoutMs: 0 },
    { ...job, timeoutMs: "30000" },
    null,
  ]) {
    assert.equal(parseShot(body), null);
  }
});
