// Pure logic: node --test job.test.mjs
import assert from "node:assert/strict";
import { test } from "node:test";
import { parseJob } from "./job.mjs";

const token = "t".repeat(64);

test("takes the export view of a deck with a token and a format", () => {
  assert.deepEqual(parseJob({ url: "http://vendas.apps.promofarma.int:8081/?exportar", token, format: "pptx" }), {
    url: "http://vendas.apps.promofarma.int:8081/?exportar",
    token,
    format: "pptx",
  });
});

test("refuses other addresses, schemes, formats and tokens", () => {
  for (const body of [
    { url: "http://vendas.apps.promofarma.int:8081/", token, format: "pdf" },
    { url: "file:///etc/passwd?exportar", token, format: "pdf" },
    { url: "http://user:pass@vendas.apps.promofarma.int/?exportar", token, format: "pdf" },
    { url: "http://vendas.apps.promofarma.int/?exportar", token, format: "docx" },
    { url: "http://vendas.apps.promofarma.int/?exportar", token: "short", format: "pdf" },
    null,
  ]) {
    assert.equal(parseJob(body), null);
  }
});
