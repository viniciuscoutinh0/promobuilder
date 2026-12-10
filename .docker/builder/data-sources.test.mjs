// Pure logic, runs anywhere: node --test data-sources.test.mjs
import assert from "node:assert/strict";
import { mkdir, mkdtemp, rm, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { test } from "node:test";
import { readDataSources } from "./data-sources.mjs";

async function project(files) {
  const directory = await mkdtemp(path.join(tmpdir(), "data-sources-"));
  for (const [name, contents] of Object.entries(files)) {
    await mkdir(path.dirname(path.join(directory, name)), { recursive: true });
    await writeFile(path.join(directory, name), contents);
  }
  return directory;
}

test("lists the company queries and datasets the code names, once each", async () => {
  const directory = await project({
    "src/data/vendas.ts": 'const a = await pb.api.query<Venda>("vendas_por_semana", { mes });\nconst b = await pb.api.query(\'vendas_por_semana\');',
    "src/data/lojas.tsx": "pb.api.dataset<Loja>(`lojas`).list()\n// pb.api.query(\"commented_out\")\n/* pb.api.dataset(\"old\") */\nconst url = \"https://x\"; pb.api.query<Array<Row>>(\"nested_type\")",
    "src/data/notes.md": 'pb.api.query("ignored")',
    "db/queries/x.ts": 'pb.api.query("outside_src")',
    "src/lib/promobuilder.ts": '// const { data } = await pb.api.query<Row>("example_in_a_comment")',
  });
  try {
    assert.deepEqual(await readDataSources(directory, (file) => file === "src/lib/promobuilder.ts"), { queries: ["nested_type", "vendas_por_semana"], datasets: ["lojas"] });
  } finally {
    await rm(directory, { recursive: true });
  }
});

test("reads nothing from a project without src", async () => {
  const directory = await project({ "README.md": "x" });
  try {
    assert.deepEqual(await readDataSources(directory, () => false), { queries: [], datasets: [] });
  } finally {
    await rm(directory, { recursive: true });
  }
});
