// Pure logic, runs anywhere: node --test db-files.test.mjs
import assert from "node:assert/strict";
import { mkdir, mkdtemp, rm, symlink, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { test } from "node:test";
import { DB } from "./contract.mjs";
import { readDbFiles } from "./db-files.mjs";

async function project(files) {
  const directory = await mkdtemp(path.join(tmpdir(), "db-files-"));
  for (const [name, contents] of Object.entries(files)) {
    await mkdir(path.dirname(path.join(directory, name)), { recursive: true });
    await writeFile(path.join(directory, name), contents);
  }
  return directory;
}

test("reads the migrations and queries of a project, without other files", async () => {
  const directory = await project({
    [`${DB.migrations}/001_create_tasks.sql`]: "CREATE TABLE tasks (id INTEGER PRIMARY KEY);",
    [`${DB.queries}/open_tasks.sql`]: "SELECT * FROM tasks",
    [`${DB.queries}/notes.md`]: "not sql",
  });
  try {
    assert.deepEqual(await readDbFiles(directory), {
      files: {
        migrations: { "001_create_tasks.sql": "CREATE TABLE tasks (id INTEGER PRIMARY KEY);" },
        queries: { "open_tasks.sql": "SELECT * FROM tasks" },
      },
    });
  } finally {
    await rm(directory, { recursive: true });
  }
});

test("accepts a seed migration as large as the platform writes, and refuses a larger file", async () => {
  const directory = await project({ [`${DB.migrations}/002_seed_tasks.sql`]: "-".repeat(DB.maxFileBytes) });
  try {
    assert.equal((await readDbFiles(directory)).files.migrations["002_seed_tasks.sql"].length, DB.maxFileBytes);

    await writeFile(path.join(directory, DB.migrations, "002_seed_tasks.sql"), "-".repeat(DB.maxFileBytes + 1));
    assert.match((await readDbFiles(directory)).error, /002_seed_tasks\.sql is larger than/);
  } finally {
    await rm(directory, { recursive: true });
  }
});

test("refuses database folders larger in all than the platform writes", async () => {
  const files = {};
  const count = Math.floor(DB.maxTotalBytes / DB.maxFileBytes);
  for (let i = 0; i < count; i++) {
    files[`${DB.migrations}/${String(i).padStart(3, "0")}_seed.sql`] = "-".repeat(DB.maxFileBytes);
  }
  files[`${DB.queries}/one_more.sql`] = "-".repeat(DB.maxTotalBytes - count * DB.maxFileBytes + 1);
  const directory = await project(files);
  try {
    assert.match((await readDbFiles(directory)).error, /together are larger than/);
  } finally {
    await rm(directory, { recursive: true });
  }
});

test("never follows a committed symlink", async () => {
  const directory = await project({ "secret.sql": "x" });
  try {
    await mkdir(path.join(directory, DB.queries), { recursive: true });
    await symlink(path.join(directory, "secret.sql"), path.join(directory, DB.queries, "leak.sql"));
    assert.match((await readDbFiles(directory)).error, /leak\.sql must be a regular file/);
  } finally {
    await rm(directory, { recursive: true });
  }
});
