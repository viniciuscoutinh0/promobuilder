import { mkdir } from "node:fs/promises";
import path from "node:path";
import { run } from "./run.mjs";
import { typecheck } from "./typecheck.mjs";

// Output of each step kept for the agent; the end of the output holds the summary.
const MAX_STEP_OUTPUT = 12_000;

// Environment of commands that run project code: no colors, nothing from the checker itself.
const QUIET = { NO_COLOR: "1", FORCE_COLOR: "0", CI: "1" };

// Type check, tests and lint of a project already extracted in workdir with node_modules linked.
// Every step runs, even after a failure, so the agent sees all problems at once. only: "typecheck"
// runs the type check alone. Returns {ok, steps: [{name, ok, output, timedOut}]}.
export async function runChecks(workdir, { template, deadline, only = null }) {
  const bin = (name) => path.join(template, "node_modules/.bin", name);
  const remaining = () => Math.max(1, deadline - Date.now());
  const tmp = path.join(workdir, ".tmp");
  await mkdir(tmp, { recursive: true });

  const types = await typecheck(workdir, { tsc: bin("tsc"), deadline });
  if (only === "typecheck") {
    return finish([{ name: "typecheck", ok: types.ok, output: types.output, timedOut: Boolean(types.timedOut) }]);
  }

  // Tests execute project code: own process group, killed when the run ends. The native config
  // loader never writes a bundled config next to the read-only node_modules.
  const tests = await run(bin("vitest"), ["run", "--config", path.join(template, "vitest.platform.config.mjs"), "--configLoader", "native", "--reporter=dot"], {
    cwd: workdir,
    env: { BUILD_ROOT: workdir, TMPDIR: tmp, HOME: tmp, NODE_ENV: "test", ...QUIET },
    timeoutMs: remaining(),
    killGroup: true,
  });

  // Errors only: warnings never fail the check and would bury the errors.
  const lint = await run(bin("oxlint"), ["--format", "unix", "--quiet"], {
    cwd: workdir,
    env: QUIET,
    timeoutMs: remaining(),
  });

  return finish([
    { name: "typecheck", ok: types.ok, output: types.output, timedOut: Boolean(types.timedOut) },
    { name: "tests", ok: tests.ok, output: tests.output, timedOut: tests.timedOut },
    { name: "lint", ok: lint.ok, output: lint.output, timedOut: lint.timedOut },
  ]);
}

function finish(results) {
  const steps = results.map((step) => ({ ...step, output: step.output.trim().slice(-MAX_STEP_OUTPUT) }));

  return { ok: steps.every((step) => step.ok), steps };
}
