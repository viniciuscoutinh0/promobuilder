import assert from "node:assert/strict";
import { test } from "node:test";
import { contract } from "./contract.mjs";
import { parseJob } from "./job.mjs";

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
