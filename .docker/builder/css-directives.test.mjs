// Pure logic, runs anywhere: node --test css-directives.test.mjs
import assert from "node:assert/strict";
import { mkdir, mkdtemp, rm, symlink, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { test } from "node:test";
import { cssRefusal } from "./css-directives.mjs";

const ALLOWED = new Set(["tailwindcss", "tw-animate-css", "shadcn"]);

async function check(files, run = (directory) => cssRefusal(directory, ALLOWED)) {
  const directory = await mkdtemp(path.join(tmpdir(), "css-directives-"));
  try {
    for (const [name, contents] of Object.entries(files)) {
      await mkdir(path.dirname(path.join(directory, name)), { recursive: true });
      await writeFile(path.join(directory, name), contents);
    }
    return await run(directory);
  } finally {
    await rm(directory, { recursive: true });
  }
}

test("accepts the template's stylesheet", async () => {
  const css = '@import "tailwindcss";\n@import "tw-animate-css";\n@import "shadcn/tailwind.css";\n@import "./design-tokens.css";\n';
  assert.equal(await check({ "src/index.css": css, "src/design-tokens.css": ":root {}" }), null);
});

test("accepts a plugin that is an allowed package", async () => {
  assert.equal(await check({ "src/index.css": '@plugin "tw-animate-css";' }), null);
});

test("refuses a plugin or config that loads a file of the project", async (t) => {
  for (const css of ['@plugin "./x.mjs";', "@plugin './x.mjs';", '@config "../tailwind.config.js";', '@PLUGIN "./x.mjs";', '@plugin "src/x.mjs";', '@plugin "tw-animate-css/../../src/x.mjs";']) {
    await t.test(css, async () => {
      assert.match(await check({ "src/x.mjs": "", "src/styles/app.css": css }), /src\/styles\/app\.css/);
    });
  }
});

test("refuses an escaped at-rule name the check cannot read", async () => {
  assert.notEqual(await check({ "src/index.css": '@pl\\75gin "./x.mjs";' }), null);
});

test("refuses an import from outside the project", async (t) => {
  for (const css of ['@import "/workspaces/other/src/evil.css";', '@import "../../evil.css";', "@import url(/etc/evil.css);", '@reference "file:///workspaces/other/evil.css";']) {
    await t.test(css, async () => {
      assert.notEqual(await check({ "src/index.css": css }), null);
    });
  }
});

test("checks every kind of stylesheet a build processes", async () => {
  assert.notEqual(await check({ "src/a.scss": '@plugin "./x.mjs";' }), null);
});

test("refuses a stylesheet that is a symlink", async () => {
  const refusal = await check({}, async (directory) => {
    await mkdir(path.join(directory, "src"));
    await symlink("/etc/hostname", path.join(directory, "src/index.css"));
    return cssRefusal(directory, ALLOWED);
  });
  assert.notEqual(refusal, null);
});
