// The company data a presentation's code names (pb.api.query("x") and pb.api.dataset("x")), read
// from an exported commit for the platform, which fails the build when the project may not use one
// of them (docs/design.md, "Modo apresentação"). The gateway refuses them anyway; the build says so
// before anyone presents the deck.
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
    // Never follow a committed symlink.
    if (entry.isSymbolicLink()) continue;
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) await sourceFiles(full, found);
    else if (entry.isFile() && SOURCE.test(entry.name)) found.push(full);
    if (found.length > MAX_FILES) break;
  }
  return found;
}

// {queries: [names], datasets: [names]}, sorted and without repeats. `skip` lists files relative to
// the project that are not the project's own code (the SDK, whose comments show example names).
export async function readDataSources(directory, skip = []) {
  const skipped = new Set(skip.map((file) => path.join(directory, file)));
  const sources = { query: new Set(), dataset: new Set() };
  const src = path.join(directory, "src");
  try {
    if (!(await lstat(src)).isDirectory()) return { queries: [], datasets: [] };
  } catch {
    return { queries: [], datasets: [] };
  }
  for (const file of (await sourceFiles(src)).slice(0, MAX_FILES)) {
    if (skipped.has(file) || (await lstat(file)).size > MAX_FILE_BYTES) continue;
    const code = (await readFile(file, "utf8")).replace(COMMENTS, "$1");
    for (const match of code.matchAll(CALL)) sources[match[1]].add(match[3]);
  }
  return { queries: [...sources.query].sort(), datasets: [...sources.dataset].sort() };
}
