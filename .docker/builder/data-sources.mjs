// The company data a project's code names (pb.api.query("x") and pb.api.dataset("x")), read from an
// exported commit for the platform, which decides by the kind of project whether the build fails
// on one the project may not use (docs/design.md, "Modo apresentação").
import { lstat, readdir, readFile } from "node:fs/promises";
import path from "node:path";

const SOURCE = /\.(?:ts|tsx)$/;
// The SDK call with a literal name, optionally typed: pb.api.query<Array<Row>>("vendas", ...).
const CALL = /\bpb\s*\.\s*api\s*\.\s*(query|dataset)\s*(?:<(?:[^<>()]|<[^<>()]*>)*>)?\s*\(\s*(["'`])([^"'`$]+)\2/g;
// Comments, so a commented-out call never fails the build. Good enough for code: a "//" inside a
// string on the same line as a call could hide it, and the gateway still refuses it at runtime.
const COMMENTS = /\/\*[\s\S]*?\*\/|(^|[^:"'`\\])\/\/[^\n]*/g;
const MAX_FILES = 2000;
const MAX_FILE_BYTES = 1_000_000;

async function sourceFiles(dir, found = []) {
  for (const entry of await readdir(dir, { withFileTypes: true })) {
    if (entry.isSymbolicLink()) continue;
    const full = path.join(dir, entry.name);
    if (found.length > MAX_FILES) break;
    if (entry.isDirectory()) await sourceFiles(full, found);
    else if (entry.isFile() && SOURCE.test(entry.name)) found.push(full);
  }
  return found;
}

// {queries: [names], datasets: [names]}, sorted and without repeats. Files for which
// isPlatform(path relative to the project) holds are not the project's own code (the SDK, whose
// comments show example names).
export async function readDataSources(directory, isPlatform) {
  const sources = { query: new Set(), dataset: new Set() };
  const src = path.join(directory, "src");
  try {
    if (!(await lstat(src)).isDirectory()) return { queries: [], datasets: [] };
  } catch {
    return { queries: [], datasets: [] };
  }
  for (const file of (await sourceFiles(src)).slice(0, MAX_FILES)) {
    if (isPlatform(path.relative(directory, file)) || (await lstat(file)).size > MAX_FILE_BYTES) continue;
    const code = (await readFile(file, "utf8")).replace(COMMENTS, "$1");
    for (const match of code.matchAll(CALL)) sources[match[1]].add(match[3]);
  }
  return { queries: [...sources.query].sort(), datasets: [...sources.dataset].sort() };
}
