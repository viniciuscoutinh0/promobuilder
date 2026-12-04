// The builder's half of the contract with the platform: contract-fixtures.json holds answers the
// builder gives, and tests/Feature/Services/Builder/BuilderContractTest.php feeds the same file
// into the platform's DTOs. Pure logic, runs anywhere: node --test contract.test.mjs
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { checksFailureKind } from "./checks/gate.mjs";
import { buildFailure, visualRefusal } from "./contract.mjs";
import { inspect } from "./visual/edit.mjs";

const fixtures = JSON.parse(readFileSync(new URL("./contract-fixtures.json", import.meta.url), "utf8"));

test("every failed build fixture is a build failure the builder can answer", () => {
  for (const [name, fixture] of Object.entries(fixtures.build)) {
    if (fixture.ok) {
      continue;
    }
    const { failure, log, ok, ...files } = fixture;
    assert.deepEqual(buildFailure(failure, log, files), fixture, name);
  }
});

test("refuses failure kinds the platform does not know", () => {
  assert.throws(() => buildFailure("flaky", "log"), /Unknown build failure kind/);
});

test("a failed check is reported as the kind of its first failed step, a timeout before any", () => {
  assert.equal(checksFailureKind(fixtures.check.steps), "tests");
  assert.equal(checksFailureKind([{ name: "typecheck", ok: false }, { name: "lint", ok: false }]), "typecheck");
  assert.equal(checksFailureKind([{ name: "typecheck", ok: false }, { name: "tests", ok: false, timedOut: true }]), "timeout");
});

test("inspects an element in the shape of the fixture", () => {
  const { source, line, column } = fixtures.visual;

  assert.deepEqual({ ok: true, element: inspect(source, line, column) }, fixtures.visual.inspect);
});

test("refuses an element it cannot find in the shape of the fixture, and leaves other errors to the server", () => {
  let error;
  try {
    inspect(fixtures.visual.source, 1, 0);
  } catch (caught) {
    error = caught;
  }

  assert.deepEqual(visualRefusal(error), fixtures.visual.refusal);
  assert.equal(visualRefusal(new Error("bug")), null);
});
