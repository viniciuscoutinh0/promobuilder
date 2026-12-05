// The .sql files of the app's database folders, read from an exported commit for the platform.
import { lstat, readdir, readFile } from "node:fs/promises";
import path from "node:path";
import { DB } from "./contract.mjs";

// {files: {migrations: {name: sql}, queries: {name: sql}}}, or {error} for a folder the platform
// would not have written.
export async function readDbFiles(directory) {
  const { maxFiles, maxFileBytes, maxTotalBytes } = DB;
  const files = {};
  let total = 0;
  for (const kind of ["migrations", "queries"]) {
    const relative = DB[kind];
    files[kind] = {};
    const dir = path.join(directory, relative);
    let info;
    try {
      info = await lstat(dir);
    } catch (error) {
      if (error?.code === "ENOENT") continue;
      return { error: `Could not read ${relative}: ${error?.message ?? error}` };
    }
    if (!info.isDirectory()) {
      return { error: `${relative} must be a directory.` };
    }
    const names = (await readdir(dir)).filter((name) => name.endsWith(".sql")).sort();
    if (names.length > maxFiles) {
      return { error: `${relative} has more than ${maxFiles} files.` };
    }
    for (const name of names) {
      // lstat: a committed symlink must never be followed.
      const file = await lstat(path.join(dir, name));
      if (!file.isFile()) {
        return { error: `${relative}/${name} must be a regular file.` };
      }
      if (file.size > maxFileBytes) {
        return { error: `${relative}/${name} is larger than ${maxFileBytes} bytes.` };
      }
      total += file.size;
      if (total > maxTotalBytes) {
        return { error: `${DB.migrations} and ${DB.queries} together are larger than ${maxTotalBytes} bytes.` };
      }
      files[kind][name] = await readFile(path.join(dir, name), "utf8");
    }
  }
  return { files };
}
