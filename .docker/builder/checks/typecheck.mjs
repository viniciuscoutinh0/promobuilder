import { lstat } from "node:fs/promises";
import path from "node:path";
import { run } from "./run.mjs";

// The app's compiler options. Agents and the editor cannot change it (protected file), and new
// projects get "strict" from the template while older projects keep their looser config.
const TSCONFIG = "tsconfig.app.json";

// Type checks an exported project with tsc. vite build only strips types, so without this step a
// type error ships and breaks at runtime. Returns {ok, output, timedOut}; output is meant for the build log.
export async function typecheck(workdir, { tsc, deadline, budgetMs }) {
  let info;
  try {
    // lstat: a committed symlink (to a file outside the project) must never be followed.
    info = await lstat(path.join(workdir, TSCONFIG));
  } catch (error) {
    if (error?.code === "ENOENT") {
      return { ok: true, output: `Type check skipped: ${TSCONFIG} not found.\n` };
    }
    return { ok: false, output: `Could not read ${TSCONFIG}: ${error?.message ?? error}` };
  }
  if (!info.isFile()) {
    return { ok: false, output: `${TSCONFIG} must be a regular file.` };
  }

  const result = await run(tsc, ["-p", TSCONFIG, "--noEmit", "--pretty", "false"], {
    cwd: workdir,
    timeoutMs: deadline - Date.now(),
    budgetMs,
  });
  return result.ok
    ? { ok: true, output: "", timedOut: false }
    : { ok: false, output: `Type check failed (tsc):\n${result.output}`, timedOut: result.timedOut };
}
