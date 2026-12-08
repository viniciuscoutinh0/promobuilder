// Pure logic, runs anywhere: node --test email-files.test.mjs
import assert from "node:assert/strict";
import { mkdir, mkdtemp, rm, symlink, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { test } from "node:test";
import { EMAILS } from "./contract.mjs";
import { readEmailFiles } from "./email-files.mjs";

async function project(files) {
  const directory = await mkdtemp(path.join(tmpdir(), "email-files-"));
  for (const [name, contents] of Object.entries(files)) {
    await mkdir(path.dirname(path.join(directory, name)), { recursive: true });
    await writeFile(path.join(directory, name), contents);
  }
  return directory;
}

test("reads the html and json templates, without other files", async () => {
  const directory = await project({
    [`${EMAILS.dir}/pedido.html`]: "<p>Pedido {{numero}}</p>",
    [`${EMAILS.dir}/pedido.json`]: '{"subject":"Pedido"}',
    [`${EMAILS.dir}/notes.md`]: "not a template",
  });
  try {
    assert.deepEqual(await readEmailFiles(directory), {
      files: { "pedido.html": "<p>Pedido {{numero}}</p>", "pedido.json": '{"subject":"Pedido"}' },
    });
  } finally {
    await rm(directory, { recursive: true });
  }
});

test("answers no files for a project without the folder", async () => {
  const directory = await project({ "src/main.tsx": "" });
  try {
    assert.deepEqual(await readEmailFiles(directory), { files: {} });
  } finally {
    await rm(directory, { recursive: true });
  }
});

test("refuses a file larger than the limit and a symlink", async () => {
  const large = await project({ [`${EMAILS.dir}/grande.html`]: "-".repeat(EMAILS.maxFileBytes + 1) });
  const linked = await project({ "secret.txt": "x" });
  await mkdir(path.join(linked, EMAILS.dir));
  await symlink(path.join(linked, "secret.txt"), path.join(linked, EMAILS.dir, "link.html"));
  try {
    assert.match((await readEmailFiles(large)).error, /larger than/);
    assert.match((await readEmailFiles(linked)).error, /regular file/);
  } finally {
    await rm(large, { recursive: true });
    await rm(linked, { recursive: true });
  }
});
