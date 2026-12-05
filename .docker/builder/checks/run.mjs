import { spawn } from "node:child_process";

// Runs a command and collects stdout and stderr together. Never throws on a non-zero exit.
// timeoutMs is what is left of the build's budget; budgetMs is the whole budget, named in the
// timeout message. Resolves {ok, output, timedOut}.
// killGroup runs the command in its own process group and kills the whole group when it ends or
// times out, so processes started by untrusted code (tests) never outlive the run.
export function run(command, args, options = {}) {
  const { timeoutMs = 120_000, budgetMs = timeoutMs, input, env, killGroup = false, ...spawnOptions } = options;
  return new Promise((resolve) => {
    const child = spawn(command, args, {
      ...spawnOptions,
      detached: killGroup,
      env: { PATH: process.env.PATH, NODE_ENV: "production", ...env },
    });
    const kill = () => {
      try {
        if (killGroup) process.kill(-child.pid, "SIGKILL");
        else child.kill("SIGKILL");
      } catch {
        // Already gone.
      }
    };
    let output = "";
    let timedOut = false;
    const append = (chunk) => {
      output += chunk.toString();
    };
    child.stdout?.on("data", append);
    child.stderr?.on("data", append);
    const timer = setTimeout(() => {
      timedOut = true;
      output += `\nBuild timed out after ${budgetMs / 1000}s.`;
      kill();
    }, Math.max(1, timeoutMs));
    child.on("error", (error) => {
      output += `\n${error.message}`;
    });
    child.on("close", (code) => {
      clearTimeout(timer);
      if (killGroup) kill();
      resolve({ ok: code === 0 && !timedOut, output, timedOut });
    });
    if (input !== undefined) {
      child.stdin.end(input);
    }
  });
}
