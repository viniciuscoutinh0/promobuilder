import { spawn } from "node:child_process";

// Runs a command and collects stdout and stderr together. Never throws on a non-zero exit.
// timeoutMs is what is left of the build's budget; budgetMs is the whole budget, named in the
// timeout message (the platform recognises "Build timed out after" and skips the auto-fix).
export function run(command, args, options = {}) {
  const { timeoutMs = 120_000, budgetMs = timeoutMs, input, env, ...spawnOptions } = options;
  return new Promise((resolve) => {
    const child = spawn(command, args, { ...spawnOptions, env: { PATH: process.env.PATH, NODE_ENV: "production", ...env } });
    let output = "";
    const append = (chunk) => {
      output += chunk.toString();
    };
    child.stdout?.on("data", append);
    child.stderr?.on("data", append);
    const timer = setTimeout(() => {
      output += `\nBuild timed out after ${budgetMs / 1000}s.`;
      child.kill("SIGKILL");
    }, Math.max(1, timeoutMs));
    child.on("error", (error) => {
      output += `\n${error.message}`;
    });
    child.on("close", (code) => {
      clearTimeout(timer);
      resolve({ ok: code === 0, output });
    });
    if (input !== undefined) {
      child.stdin.end(input);
    }
  });
}
