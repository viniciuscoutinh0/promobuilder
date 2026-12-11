// Tailwind runs the JavaScript an @plugin or @config names, inside the builder, which sees every
// project: only allowed packages may be named there. Imports stay inside the project, so a
// stylesheet of another workspace never brings its own @plugin in.
import { readdir, readFile } from "node:fs/promises";
import path from "node:path";

const STYLESHEET = /\.(css|pcss|postcss|sss|scss|sass|less|styl|stylus)$/i;
const LOADS_CODE = /@(plugin|config)\b\s*([^;{]*)/gi;
const IMPORTS = /@(import|reference)\b\s*(?:url\(\s*)?(["']?)([^"')\s;]*)\2/gi;
// A CSS escape in an at-rule name ("@pl\75gin") hides it from the patterns above.
const ESCAPED_AT_RULE = /@[\w-]*\\/;

/**
 * @param {string} directory The exported project.
 * @param {Set<string>} allowedPackages Packages the project's kind may use.
 * @returns {Promise<string|null>} Why the build is refused, or null.
 */
export async function cssRefusal(directory, allowedPackages) {
  const entries = await readdir(directory, { recursive: true, withFileTypes: true });

  for (const entry of entries) {
    if (!STYLESHEET.test(entry.name) || entry.isDirectory()) {
      continue;
    }
    const file = path.join(entry.parentPath, entry.name);
    const name = path.relative(directory, file);
    if (!entry.isFile()) {
      return `${name} must be a regular file.`;
    }

    const css = await readFile(file, "utf8");
    if (ESCAPED_AT_RULE.test(css)) {
      return `${name}: escaped at-rule names are not allowed.`;
    }
    for (const [, rule, argument] of css.matchAll(LOADS_CODE)) {
      const target = argument.trim().replace(/^(["'])(.*)\1$/, "$2");
      if (!allowedPackages.has(target)) {
        return `${name}: @${rule.toLowerCase()} may only name an allowed package, not ${argument.trim() || "nothing"}.`;
      }
    }
    for (const [, rule, , target] of css.matchAll(IMPORTS)) {
      const relative = target.startsWith("./") || target.startsWith("../");
      const outside = relative && path.relative(directory, path.resolve(path.dirname(file), target)).startsWith("..");
      if (target.startsWith("/") || target.includes(":") || outside) {
        return `${name}: @${rule.toLowerCase()} must stay inside the project, not ${target}.`;
      }
    }
  }

  return null;
}
