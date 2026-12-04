// What the platform (PHP) and the builder agree on, read by both from contract.json: the
// platform's tests check its enums and rules against the same file.
import { readFileSync } from "node:fs";

const contract = JSON.parse(readFileSync(new URL("./contract.json", import.meta.url), "utf8"));

export const ID_PATTERN = new RegExp(`^${contract.publicIdPattern}$`);
// Root-level files a build tool would load and execute; removed from every export.
export const BUILD_CONFIG_PATTERN = new RegExp(contract.buildConfigPattern, "i");
// SDK, its test fake and test types: always the platform's copy, never the project's.
export const PLATFORM_FILES = contract.platformFiles;

const BUILD_FAILURES = new Set(contract.buildFailures);
const VISUAL_REFUSALS = new Set(contract.visualRefusals);

// A failed build: kind tells the platform whether a code change can repair it (BuildFailure in PHP).
export function buildFailure(kind, log, extra = {}) {
  if (!BUILD_FAILURES.has(kind)) {
    throw new Error(`Unknown build failure kind: ${kind}`);
  }
  return { ok: false, failure: kind, log, ...extra };
}

// The answer to an element the builder cannot read or edit (VisualRefusal in PHP); null for any
// other error, which is a builder bug and not the element's fault.
export function visualRefusal(error) {
  return VISUAL_REFUSALS.has(error?.reason) ? { ok: false, reason: error.reason, message: error.message } : null;
}
