// The email templates of the app (emails/*.html and emails/*.json), read from an exported commit for
// the platform, which validates them and freezes them in the version (ADR 0012).
import { lstat, readdir, readFile } from "node:fs/promises";
import path from "node:path";
import { EMAILS } from "./contract.mjs";

// {files: {"<name>.html": contents, "<name>.json": contents}}, or {error} for a folder the platform
// could not take.
export async function readEmailFiles(directory) {
  const { dir: relative, maxFiles, maxFileBytes } = EMAILS;
  const dir = path.join(directory, relative);
  let info;
  try {
    info = await lstat(dir);
  } catch (error) {
    if (error?.code === "ENOENT") return { files: {} };
    return { error: `Could not read ${relative}: ${error?.message ?? error}` };
  }
  if (!info.isDirectory()) {
    return { error: `${relative} must be a directory.` };
  }
  const names = (await readdir(dir)).filter((name) => name.endsWith(".html") || name.endsWith(".json")).sort();
  if (names.length > maxFiles) {
    return { error: `${relative} has more than ${maxFiles} template files.` };
  }
  const files = {};
  for (const name of names) {
    // lstat: a committed symlink must never be followed.
    const file = await lstat(path.join(dir, name));
    if (!file.isFile()) {
      return { error: `${relative}/${name} must be a regular file.` };
    }
    if (file.size > maxFileBytes) {
      return { error: `${relative}/${name} is larger than ${maxFileBytes} bytes.` };
    }
    files[name] = await readFile(path.join(dir, name), "utf8");
  }
  return { files };
}
