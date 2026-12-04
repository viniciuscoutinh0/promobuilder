// Build gate of projects created from the vitest template (docs/design.md, 8f): their type check,
// tests and lint errors run in the isolated checker before vite build, and any failure fails the
// build. The builder never runs project code itself: it sees every project's files.

const HEADINGS = {
  // typecheck.mjs already starts its output with "Type check failed (tsc):".
  typecheck: null,
  tests: "Tests failed (vitest):",
  lint: "Lint errors (oxlint):",
};

// Why a check failed, as a build failure kind: a timeout first (no code change repairs it), else
// the first failed step in the order they run (typecheck, tests, lint).
export function checksFailureKind(steps) {
  const failed = steps.filter((step) => !step.ok);
  if (failed.some((step) => step.timedOut)) {
    return "timeout";
  }
  return ["typecheck", "tests", "lint"].find((name) => failed.some((step) => step.name === name)) ?? "code";
}

// The build log of a failed check, read by people and by the auto-fix: each failed step with its output.
export function checksFailureLog(steps) {
  const failed = steps.filter((step) => !step.ok);
  const sections = failed.map((step) => {
    const heading = step.name in HEADINGS ? HEADINGS[step.name] : `${step.name} failed:`;
    const output = String(step.output ?? "").trim();
    return heading === null || output.startsWith(heading) ? output : `${heading}\n${output}`;
  });
  return [`Checks failed (${failed.map((step) => step.name).join(", ")}).`, ...sections].join("\n\n");
}

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// Sends a project archive (tar) to the checker. The checker takes one project at a time, so a
// busy answer is retried until the deadline, unless waitWhenBusy is false. Returns {ok, steps}
// or {ok: false, busy: true}; throws when the checker is unreachable or fails.
export async function askChecker(archive, { url, deadline, fetch = globalThis.fetch, retryMs = 1_000, waitWhenBusy = true }) {
  for (;;) {
    const remaining = deadline - Date.now();
    if (remaining <= 0) {
      return { ok: false, busy: true, steps: [] };
    }
    const response = await fetch(`${url}/check`, {
      method: "POST",
      headers: { "content-type": "application/x-tar" },
      body: archive,
      signal: AbortSignal.timeout(remaining),
    });
    if (response.status === 429) {
      await response.body?.cancel();
      if (!waitWhenBusy) {
        return { ok: false, busy: true, steps: [] };
      }
      await sleep(Math.min(retryMs, Math.max(0, deadline - Date.now())));
      continue;
    }
    const result = await response.json();
    if (!response.ok) {
      throw new Error(result?.error ?? `Checker answered ${response.status}.`);
    }
    return { ok: Boolean(result.ok), steps: Array.isArray(result.steps) ? result.steps : [] };
  }
}
