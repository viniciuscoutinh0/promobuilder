// Runs inside the builder image, where the template's node_modules (and so tsc) exist:
// docker run --rm --read-only --tmpfs /tmp -v "$PWD/.docker/builder:/src" -v "$PWD/resources/project-template:/project-template:ro" \
//   --entrypoint node lovable-promobuilder_builder --test /src/checks/
import assert from "node:assert/strict";
import { existsSync } from "node:fs";
import { cp, mkdir, mkdtemp, readFile, rm, symlink, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { after, test } from "node:test";
import { typecheck } from "./typecheck.mjs";

const TEMPLATE = process.env.TEMPLATE_PATH ?? "/template";
const TSC = path.join(TEMPLATE, "node_modules/.bin/tsc");
const TEMPLATE_SOURCE = process.env.TEMPLATE_SOURCE ?? "/project-template";
const needsTsc = { skip: !existsSync(TSC) && `tsc not found at ${TSC}` };

const dirs = [];
after(() => Promise.all(dirs.map((dir) => rm(dir, { recursive: true, force: true }))));

async function project(files) {
  const dir = await mkdtemp(path.join(tmpdir(), "typecheck-"));
  dirs.push(dir);
  for (const [name, contents] of Object.entries(files)) {
    await mkdir(path.dirname(path.join(dir, name)), { recursive: true });
    await writeFile(path.join(dir, name), contents);
  }
  return dir;
}

const TSCONFIG = JSON.stringify({
  compilerOptions: { target: "es2023", module: "esnext", moduleResolution: "bundler", strict: true, noEmit: true, types: [] },
  include: ["src"],
});

const soon = () => Date.now() + 60_000;

test("passes a project without type errors", needsTsc, async () => {
  const dir = await project({ "tsconfig.app.json": TSCONFIG, "src/main.ts": "export const total: number = 1 + 2;\n" });

  const result = await typecheck(dir, { tsc: TSC, deadline: soon() });

  assert.equal(result.ok, true);
});

test("fails with the file, line and error code of a type error", needsTsc, async () => {
  const dir = await project({ "tsconfig.app.json": TSCONFIG, "src/main.ts": "export const total: number = \"three\";\n" });

  const result = await typecheck(dir, { tsc: TSC, deadline: soon() });

  assert.equal(result.ok, false);
  assert.match(result.output, /^Type check failed/);
  assert.match(result.output, /src\/main\.ts\(1,14\): error TS2322/);
});

test("uses the project's own compiler options", needsTsc, async () => {
  const loose = TSCONFIG.replace('"strict":true', '"strict":false');
  const dir = await project({ "tsconfig.app.json": loose, "src/main.ts": "export function double(n) { return n * 2; }\n" });

  const result = await typecheck(dir, { tsc: TSC, deadline: soon() });

  assert.equal(result.ok, true);
});

test("skips projects without tsconfig.app.json", async () => {
  const dir = await project({ "src/main.ts": "export const total: number = \"three\";\n" });

  const result = await typecheck(dir, { tsc: TSC, deadline: soon() });

  assert.equal(result.ok, true);
  assert.match(result.output, /Type check skipped/);
});

test("refuses a tsconfig.app.json that is not a regular file", async () => {
  const dir = await project({ "src/main.ts": "export {};\n" });
  await symlink("/etc/hostname", path.join(dir, "tsconfig.app.json"));

  const result = await typecheck(dir, { tsc: TSC, deadline: soon() });

  assert.equal(result.ok, false);
  assert.match(result.output, /tsconfig\.app\.json must be a regular file/);
});

test("stops at the build deadline with the build timeout message", needsTsc, async () => {
  const dir = await project({ "tsconfig.app.json": TSCONFIG, "src/main.ts": "export {};\n" });

  const result = await typecheck(dir, { tsc: TSC, deadline: Date.now() - 1, budgetMs: 120_000 });

  assert.equal(result.ok, false);
  assert.match(result.output, /Build timed out after 120s/);
});

test("new projects are type checked in strict mode", { skip: !existsSync(TEMPLATE_SOURCE) && `template not mounted at ${TEMPLATE_SOURCE}` }, async () => {
  const config = JSON.parse(await readFile(path.join(TEMPLATE_SOURCE, "tsconfig.app.json"), "utf8"));

  assert.equal(config.compilerOptions.strict, true);
});

test("the project template passes under its own tsconfig", { skip: needsTsc.skip || (!existsSync(TEMPLATE_SOURCE) && `template not mounted at ${TEMPLATE_SOURCE}`) }, async () => {
  const dir = await mkdtemp(path.join(tmpdir(), "template-"));
  dirs.push(dir);
  await cp(TEMPLATE_SOURCE, dir, { recursive: true, filter: (source) => !source.includes("node_modules") });
  await symlink(path.join(TEMPLATE, "node_modules"), path.join(dir, "node_modules"), "dir");

  const result = await typecheck(dir, { tsc: TSC, deadline: soon() });

  assert.equal(result.ok, true, result.output);
});
