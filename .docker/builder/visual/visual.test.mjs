import assert from "node:assert/strict";
import { test } from "node:test";
import { apply, inspect, VisualEditError } from "./edit.mjs";
import { markSource } from "./source-plugin.mjs";

const PAGE = `import { Button } from "@/components/ui/button";

export default function Index() {
  const items: string[] = [];
  return (
    <main className="p-8">
      <h1 className="text-2xl font-bold">
        Pedidos do dia
      </h1>
      <p className={cn("text-sm", items.length && "hidden")}>{items.length} itens</p>
      <Button variant="outline">Salvar</Button>
      <>
        <span>{"Total"}</span>
      </>
    </main>
  );
}
`;

test("marks every JSX element with its file, line and column", () => {
  const { code } = markSource(PAGE, "src/pages/Index.tsx");

  assert.match(code, /<main data-src="src\/pages\/Index.tsx:6:4" className="p-8">/);
  assert.match(code, /<h1 data-src="src\/pages\/Index.tsx:7:6" className/);
  assert.match(code, /<Button data-src="src\/pages\/Index.tsx:11:6" variant="outline">/);
  assert.match(code, /<span data-src="src\/pages\/Index.tsx:13:8">/);
  assert.doesNotMatch(code, /<data-src/);
});

test("leaves files without JSX untouched", () => {
  assert.equal(markSource("export const x = 1;\n", "src/lib/x.ts"), null);
});

test("describes an element with static text and literal classes", () => {
  const element = inspect(PAGE, 7, 6);

  assert.equal(element.tag, "h1");
  assert.equal(element.text, "Pedidos do dia");
  assert.equal(element.classEditable, true);
  assert.equal(element.className, "text-2xl font-bold");
  assert.match(element.snippet, /^ {6}<h1 className="text-2xl font-bold">\n {8}Pedidos do dia\n {6}<\/h1>$/);
});

test("reports text and classes built in code as not editable", () => {
  const element = inspect(PAGE, 10, 6);

  assert.equal(element.text, null);
  assert.equal(element.classEditable, false);
  assert.equal(element.className, null);
});

test("changes text and classes, keeping the rest of the file as it was", () => {
  const output = apply(PAGE, 7, 6, { text: "Pedidos de hoje", className: "text-3xl font-bold text-rose-600" });

  assert.match(output, /<h1 className="text-3xl font-bold text-rose-600">Pedidos de hoje<\/h1>/);
  assert.equal(output.replace(/ {6}<h1[\s\S]*?<\/h1>\n/, ""), PAGE.replace(/ {6}<h1[\s\S]*?<\/h1>\n/, ""));
});

test("adds a className to an element without one", () => {
  const output = apply(PAGE, 11, 6, { className: "w-full" });

  assert.match(output, /<Button variant="outline" className="w-full">Salvar<\/Button>/);
});

test("writes text with JSX characters as a string expression", () => {
  const output = apply(PAGE, 11, 6, { text: "Salvar {rascunho} <já>" });

  assert.match(output, /<Button variant="outline">\{"Salvar \{rascunho\} <já>"\}<\/Button>/);
});

test("edits text written as a string expression", () => {
  const output = apply(PAGE, 13, 8, { text: "Soma" });

  assert.match(output, /<span>Soma<\/span>/);
});

test("refuses edits it cannot make safely", () => {
  assert.throws(() => apply(PAGE, 10, 6, { text: "x" }), (error) => error instanceof VisualEditError && error.reason === "unsupported");
  assert.throws(() => apply(PAGE, 10, 6, { className: "x" }), (error) => error.reason === "unsupported");
  assert.throws(() => apply(PAGE, 7, 6, { className: 'a" onClick="x' }), (error) => error.reason === "unsupported");
  assert.throws(() => apply(PAGE, 7, 7, { text: "x" }), (error) => error.reason === "not_found");
  assert.throws(() => inspect("export default () => <div>", 1, 21), (error) => error.reason === "unparsable");
});
