// Runs inside the builder image (template node_modules with tsc, vitest and oxlint):
// docker run --rm --read-only --tmpfs /tmp -v "$PWD/.docker/builder:/src" -v "$PWD/resources/project-template:/project-template:ro" \
//   --entrypoint sh lovable-builder_builder -c 'cd /src && node --test checks/'
import assert from "node:assert/strict";
import { execFile } from "node:child_process";
import { promisify } from "node:util";
import { existsSync } from "node:fs";
import { cp, mkdir, mkdtemp, rm, symlink, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { after, test } from "node:test";
import { runChecks } from "./run-checks.mjs";

const TEMPLATE = process.env.TEMPLATE_PATH ?? "/template";
const TEMPLATE_SOURCE = process.env.TEMPLATE_SOURCE ?? "/project-template";
const ready = existsSync(path.join(TEMPLATE, "node_modules/.bin/vitest")) && existsSync(TEMPLATE_SOURCE);
const options = { skip: !ready && "needs the builder image and the template mounted at /project-template" };

const dirs = [];
after(() => Promise.all(dirs.map((dir) => rm(dir, { recursive: true, force: true }))));

// A copy of the project template plus the given files, as the checker receives it.
async function project(files = {}) {
  const dir = await mkdtemp(path.join(tmpdir(), "checks-"));
  dirs.push(dir);
  await cp(TEMPLATE_SOURCE, dir, { recursive: true, filter: (source) => !source.includes("node_modules") });
  for (const [name, contents] of Object.entries(files)) {
    await mkdir(path.dirname(path.join(dir, name)), { recursive: true });
    await writeFile(path.join(dir, name), contents);
  }
  await symlink(path.join(TEMPLATE, "node_modules"), path.join(dir, "node_modules"), "dir");
  return dir;
}

const soon = () => Date.now() + 90_000;
const step = (result, name) => result.steps.find((candidate) => candidate.name === name);

const GREETING = `export function greeting(name: string): string {
  return name.trim() === "" ? "Olá!" : \`Olá, \${name.trim()}!\`;
}
`;

test("passes the template as it is, with no tests", options, async () => {
  const result = await runChecks(await project(), { template: TEMPLATE, deadline: soon() });

  assert.equal(result.ok, true, JSON.stringify(result, null, 2));
  assert.deepEqual(result.steps.map((s) => s.name), ["typecheck", "tests", "lint"]);
});

test("runs the project's tests and reports the failing assertion", options, async () => {
  const dir = await project({
    "src/lib/greeting.ts": GREETING,
    "src/lib/greeting.test.ts": `import { expect, test } from "vitest";
import { greeting } from "./greeting";

test("greets by name", () => {
  expect(greeting(" Ana ")).toBe("Olá, Ana!");
});

test("greets nobody", () => {
  expect(greeting("")).toBe("Oi!");
});
`,
  });

  const result = await runChecks(dir, { template: TEMPLATE, deadline: soon() });

  assert.equal(result.ok, false);
  assert.equal(step(result, "typecheck").ok, true);
  assert.equal(step(result, "tests").ok, false);
  assert.match(step(result, "tests").output, /greets nobody/);
  assert.match(step(result, "tests").output, /Oi!/);
  assert.doesNotMatch(step(result, "tests").output, /\u001b\[/, "no terminal colors in the output");
});

test("renders components with Testing Library and the in-memory SDK", options, async () => {
  const dir = await project({
    "src/components/ProductList.tsx": `import { useEffect, useState } from "react";
import { pb } from "@/lib/promobuilder";

type Product = { name: string; price_cents: number };

export function ProductList() {
  const [names, setNames] = useState<string[]>([]);
  useEffect(() => {
    pb.db.table<Product>("products").list({ orderBy: "name" }).then((page) => setNames(page.data.map((p) => p.name)));
  }, []);
  return <ul>{names.map((name) => <li key={name}>{name}</li>)}</ul>;
}
`,
    "src/components/ProductList.test.tsx": `import { render, screen } from "@testing-library/react";
import { expect, test } from "vitest";
import { installFakePb } from "@/lib/promobuilder-fake";
import { ProductList } from "./ProductList";

test("lists the products of the database", async () => {
  const backend = installFakePb({ tables: { products: [{ name: "Paracetamol", price_cents: 900 }, { name: "Dipirona", price_cents: 1000 }] } });

  render(<ProductList />);

  const items = await screen.findAllByRole("listitem");
  expect(items.map((item) => item.textContent)).toEqual(["Dipirona", "Paracetamol"]);
  expect(screen.getByText("Dipirona")).toBeInTheDocument();
  expect(backend.calls).toEqual(["GET /db/tables/products"]);
});
`,
  });

  const result = await runChecks(dir, { template: TEMPLATE, deadline: soon() });

  assert.equal(result.ok, true, JSON.stringify(result, null, 2));
});

test("supports the pattern the testing skill teaches: react-query, user-event and the fake's rows", options, async () => {
  const dir = await project({
    "src/components/AddProduct.tsx": `import { useMutation, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { pb } from "@/lib/promobuilder";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";

export function AddProduct() {
  const [name, setName] = useState("");
  const client = useQueryClient();
  const save = useMutation({
    mutationFn: () => pb.db.table<{ name: string }>("products").create({ name }),
    onSuccess: () => client.invalidateQueries({ queryKey: ["products"] }),
  });
  return (
    <form onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
      <label htmlFor="name">Nome</label>
      <Input id="name" value={name} onChange={(event) => setName(event.target.value)} />
      <Button type="submit">Salvar</Button>
      {save.isSuccess && <p>Produto salvo.</p>}
      {save.isError && <p role="alert">{save.error.message}</p>}
    </form>
  );
}
`,
    "src/components/AddProduct.test.tsx": `import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { expect, test } from "vitest";
import { installFakePb } from "@/lib/promobuilder-fake";
import { AddProduct } from "./AddProduct";

function renderWithQuery() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(<QueryClientProvider client={client}><AddProduct /></QueryClientProvider>);
}

test("salva o produto no banco", async () => {
  const backend = installFakePb();
  renderWithQuery();

  await userEvent.type(screen.getByLabelText("Nome"), "Dipirona");
  await userEvent.click(screen.getByRole("button", { name: "Salvar" }));

  expect(await screen.findByText("Produto salvo.")).toBeInTheDocument();
  expect(backend.rows("products").map((row) => row.name)).toEqual(["Dipirona"]);
});

test("mostra o erro do servidor", async () => {
  const backend = installFakePb();
  backend.failNext("/db/tables/products", 422, "Nome já existe.");
  renderWithQuery();

  await userEvent.type(screen.getByLabelText("Nome"), "Dipirona");
  await userEvent.click(screen.getByRole("button", { name: "Salvar" }));

  expect(await screen.findByRole("alert")).toHaveTextContent("Nome já existe.");
});
`,
  });

  const result = await runChecks(dir, { template: TEMPLATE, deadline: soon() });

  assert.equal(result.ok, true, JSON.stringify(result, null, 2));
});

test("reports type errors and lint errors along with the tests", options, async () => {
  const dir = await project({
    "src/lib/total.ts": `export const total: number = "dez";\n`,
    "src/components/Bad.tsx": `import { useState } from "react";
export function Bad({ show }: { show: boolean }) {
  if (show) {
    const [value] = useState(1);
    return <span>{value}</span>;
  }
  return null;
}
`,
  });

  const result = await runChecks(dir, { template: TEMPLATE, deadline: soon() });

  assert.equal(result.ok, false);
  assert.equal(step(result, "typecheck").ok, false);
  assert.match(step(result, "typecheck").output, /src\/lib\/total\.ts\(1,14\): error TS2322/);
  assert.equal(step(result, "tests").ok, true);
  assert.equal(step(result, "lint").ok, false);
  assert.match(step(result, "lint").output, /rules-of-hooks/);
});

test("runs the type check alone when asked, never the project's tests", options, async () => {
  const dir = await project({
    "src/lib/broken.test.ts": `import { test, expect } from "vitest";
test("fails", () => expect(1).toBe(2));
`,
    "src/lib/typo.ts": `export const total: number = "zero";
`,
  });

  const result = await runChecks(dir, { template: TEMPLATE, deadline: soon(), only: "typecheck" });

  assert.deepEqual(result.steps.map((candidate) => candidate.name), ["typecheck"]);
  assert.equal(result.ok, false);
  assert.match(step(result, "typecheck").output, /typo\.ts/);
});

test("stops a test that never ends at the deadline and leaves no process behind", options, async () => {
  const dir = await project({
    "src/lib/hang.test.ts": `import { test } from "vitest";
import { spawn } from "node:child_process";
test("hangs", async () => {
  spawn("sleep", ["313"], { stdio: "ignore" });
  await new Promise(() => {});
});
`,
  });

  const result = await runChecks(dir, { template: TEMPLATE, deadline: Date.now() + 15_000 });

  assert.equal(step(result, "tests").ok, false);
  assert.match(step(result, "tests").output, /timed out|Timed out/);
  const { stdout } = await promisify(execFile)("ps", ["-o", "args"]);
  assert.doesNotMatch(stdout, /sleep 313/);
});
