// Pure logic, runs anywhere: node --test build-guard.test.mjs
import assert from "node:assert/strict";
import { mkdir, mkdtemp, realpath, rm, symlink, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { test } from "node:test";
import { isAllowedModule } from "./build-guard.mjs";

test("allows the project's files and refuses any other path", async () => {
  const base = await realpath(await mkdtemp(path.join(tmpdir(), "build-guard-")));
  try {
    const project = path.join(base, "project");
    const packages = path.join(base, "template/node_modules");
    const other = path.join(base, "workspaces/other");
    await mkdir(path.join(project, "src"), { recursive: true });
    await mkdir(path.join(packages, "react"), { recursive: true });
    await mkdir(other, { recursive: true });
    await writeFile(path.join(project, "src/main.ts"), "");
    await writeFile(path.join(packages, "react/index.js"), "");
    await writeFile(path.join(other, "secret.sql"), "");
    await symlink(packages, path.join(project, "node_modules"));
    await symlink(other, path.join(project, "src/linked"));
    const roots = [project, packages];

    assert.equal(isAllowedModule(path.join(project, "src/main.ts"), roots), true);
    assert.equal(isAllowedModule(path.join(project, "node_modules/react/index.js"), roots), true);
    assert.equal(isAllowedModule("\0vite/preload-helper.js", roots), true);
    assert.equal(isAllowedModule(path.join(other, "secret.sql?raw"), roots), false);
    assert.equal(isAllowedModule(path.join(project, "src/../../workspaces/other/secret.sql?raw"), roots), false);
    assert.equal(isAllowedModule(path.join(project, "src/linked/secret.sql"), roots), false);
    assert.equal(isAllowedModule(`${project}-evil/x.ts`, roots), false);
  } finally {
    await rm(base, { recursive: true });
  }
});
