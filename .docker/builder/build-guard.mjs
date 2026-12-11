// The builder mounts every project's workspace and build: a project's import of
// "/workspaces/<other>/...?raw" or "../../../workspaces/..." would put another project's files in
// its bundle. Every module the build loads must come from the project, the template's packages or
// the platform's own tools.
import { realpathSync } from "node:fs";
import path from "node:path";

/**
 * @param {string} id A module id as Vite loads it: a path with an optional ?query, or a virtual id.
 * @param {string[]} roots Real paths of the folders a build may read.
 */
export function isAllowedModule(id, roots) {
  const file = id.split("?")[0];
  // Virtual modules ("\0...", "virtual:...") and Vite's own client ids are not files.
  if (!path.isAbsolute(file)) {
    return true;
  }
  let real;
  try {
    real = realpathSync(file);
  } catch {
    real = path.resolve(file);
  }
  return roots.some((root) => real === root || real.startsWith(root + path.sep));
}

/**
 * @param {string[]} folders The folders a build may read.
 */
export function buildGuard(folders) {
  const roots = folders.map((folder) => realpathSync(folder));
  return {
    name: "promobuilder:build-guard",
    enforce: "pre",
    load(id) {
      if (!isAllowedModule(id, roots)) {
        this.error(`${id.split("?")[0]} is outside the project: a build may only read the project's own files.`);
      }
      return null;
    },
  };
}
