import assert from "node:assert/strict";
import { test } from "node:test";
import { MAX_OUTPUT, run } from "./run.mjs";

test("keeps only the end of an output that never stops", async () => {
  const result = await run(process.execPath, ["-e", `process.stdout.write("a".repeat(${MAX_OUTPUT * 3}) + "end")`]);

  assert.equal(result.ok, true);
  assert.equal(result.output.length, MAX_OUTPUT);
  assert.ok(result.output.endsWith("aend"));
});
