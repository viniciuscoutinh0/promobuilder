// What the platform (PHP) and the builder agree on, read by both from contract.json: the
// platform's tests check its enums and rules against the same file.
import { readFileSync } from "node:fs";

const contract = JSON.parse(readFileSync(new URL("./contract.json", import.meta.url), "utf8"));
// What the platform, the builder and the deck template agree on about a presentation. The image
// keeps it at the same path relative to this folder as the repository.
export const DECK = JSON.parse(readFileSync(new URL("../../resources/deck-template/src/deck/contract.json", import.meta.url), "utf8"));

export const ID_PATTERN = new RegExp(`^${contract.publicIdPattern}$`);
// Root-level files a build tool would load and execute; removed from every export.
export const BUILD_CONFIG_PATTERN = new RegExp(contract.buildConfigPattern, "i");
// Kinds of project (ADR 0014): each builds with the packages of its own template.
export const PROJECT_KINDS = contract.projectKinds;
// Files of one kind of project that are always the platform's copy, like PLATFORM_FILES: a
// presentation's layouts, presenter and rules (ADR 0015). A path ending in "/" is a folder.
export const KIND_PLATFORM_FILES = contract.kindPlatformFiles;
// SDK, its test fake and test types: always the platform's copy, never the project's.
export const PLATFORM_FILES = contract.platformFiles;

// Every path the builder replaces with the platform's copy in a project of that kind.
function platformPaths(kind) {
  return [...PLATFORM_FILES, ...(KIND_PLATFORM_FILES[kind] ?? [])];
}

export function isPlatformPath(file, kind) {
  return platformPaths(kind).some((platform) => file === platform || (platform.endsWith("/") && file.startsWith(platform)));
}
// Largest source file the platform writes or edits (agent, code editor, Visual Edits).
export const MAX_SOURCE_BYTES = contract.maxSourceBytes;
// Database files of the app (migrations and queries), applied by the platform after the build. The
// platform writes no file into them above maxFileBytes, nor more than maxFiles per folder or
// maxTotalBytes in all, the seed migrations of import_spreadsheet included, so every file it
// accepted builds. maxTotalBytes also caps the build's answer, which carries these files.
export const DB = contract.db;
// The app's email templates (ADR 0012): emails/<name>.html and emails/<name>.json, returned with
// every build for the platform to validate and freeze in the version.
export const EMAILS = contract.emails;
// The app's routines (ADR 0022): routines/<name>.json, returned with every build for the platform
// to validate and freeze in the version.
export const ROUTINES = contract.routines;
// The app's data access rules, returned with every build for the platform to validate. The
// platform writes none above maxBytes, so a size refusal here never fails a build.
export const APP_CONFIG = contract.appConfig;
// What the checker accepts: an archive of the project up to maxArchiveBytes, without skippedDirs,
// which the checks never read (the linked node_modules; public/, where uploaded images and PDFs are
// copied; db/, the migrations and seeds the platform applies) and which can be far larger.
export const CHECKER = contract.checker;
// Time budgets, each inside the one that waits for it: the checker's own run (checkerMs) inside
// the builder's wait for the checker, upload included (checkMs); a build waits for the checks and
// then type checks and builds within buildMs. The platform's HTTP timeouts are derived from them.
export const TIMEOUTS = contract.timeouts;

// Folder of a version's build under the builds root, preview or published ("live"): nginx serves
// the same folders (.docker/nginx/default.conf).
export function buildDir(kind, project, version) {
  return contract.buildDirs[kind].replace("{project}", project).replace("{version}", String(version));
}

const BUILD_FAILURES =new Set(contract.buildFailures);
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
