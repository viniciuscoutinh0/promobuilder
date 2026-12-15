// Folders of the app the platform validates and freezes in the version, read from an exported
// commit: the email templates (emails/*.html and *.json, ADR 0012) and the routines
// (routines/*.json, ADR 0022).
import { lstat, readdir, readFile } from "node:fs/promises";
import path from "node:path";
import { EMAILS, ROUTINES } from "./contract.mjs";

export const readEmailFiles = (directory) => readFolderFiles(directory, EMAILS, [".html", ".json"]);

export const readRoutineFiles = (directory) => readFolderFiles(directory, ROUTINES, [".json"]);

// {files: {"<name>.<ext>": contents}}, or {error} for a folder the platform could not take.
async function readFolderFiles(directory, { dir: relative, maxFiles, maxFileBytes }, extensions) {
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
  const names = (await readdir(dir)).filter((name) => extensions.some((extension) => name.endsWith(extension))).sort();
  if (names.length > maxFiles) {
    return { error: `${relative} has more than ${maxFiles} files.` };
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
