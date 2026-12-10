import assert from "node:assert/strict";
import { test } from "node:test";
import { applyField, inspectField } from "./deck-fields.mjs";
import { VisualEditError } from "./edit.mjs";

const DECK = `import { defineDeck } from "@/deck/types"
import { pb } from "@/lib/promobuilder"

// Resultado da semana.
export default defineDeck({
  title: "Resultado",
  slides: [
    {
      layout: "cover",
      title: "Resultado de novembro",
      subtitle: \`Vendas contra a meta\`,
    },
    {
      layout: "numbers",
      title: "O mês em números",
      kpis: async () => {
        const rows = await pb.api.dataset("vendas")
        return [{ label: "Faturamento", value: rows[0].total }]
      },
    },
    {
      layout: "comparison",
      "title": "Ruptura",
      before: { heading: "Outubro", value: "5,2%", bullets: ["Reposição semanal"] },
      after: { heading: "Novembro", value: "4,6%", bullets: [] },
    },
    {
      layout: "table",
      title: "Lojas",
      columns: [{ key: "loja", label: "Loja" }],
      data: [{ loja: "Loja 12", vendas: 1_820_000 }],
    },
  ],
})
`;

test("reads the text of a literal field and the slide around it", () => {
  const field = inspectField(DECK, "slides.0.title");

  assert.equal(field.text, "Resultado de novembro");
  assert.match(field.snippet, /layout: "cover"/);
  assert.equal(inspectField(DECK, "slides.0.subtitle").text, "Vendas contra a meta");
  assert.equal(inspectField(DECK, "slides.2.title").text, "Ruptura");
  assert.equal(inspectField(DECK, "slides.2.before.bullets.0").text, "Reposição semanal");
  assert.equal(inspectField(DECK, "slides.3.data.0.loja").text, "Loja 12");
});

test("changes only that string in deck.ts", () => {
  const changed = applyField(DECK, "slides.0.title", "Resultado de dezembro");

  assert.equal(changed, DECK.replace('title: "Resultado de novembro"', 'title: "Resultado de dezembro"'));
});

test("keeps the type assertions around the string it changes", () => {
  const deck = DECK.replace('title: "Resultado de novembro"', 'title: "Resultado de novembro" as const').replace('bullets: ["Reposição semanal"]', 'bullets: ["Reposição semanal" satisfies string]');

  assert.match(applyField(deck, "slides.0.title", "Dezembro"), /title: "Dezembro" as const/);
  assert.match(applyField(deck, "slides.2.before.bullets.0", "Diária"), /\["Diária" satisfies string\]/);
});

test("keeps quotes and line breaks of the new text inside the string", () => {
  const changed = applyField(DECK, "slides.2.before.value", 'Meta "batida"\nde novo');

  assert.match(changed, /value: "Meta \\"batida\\"\\nde novo"/);
});

test("has no text for fields that come from code or are numbers", () => {
  assert.equal(inspectField(DECK, "slides.1.kpis.0.label").text, null);
  assert.equal(inspectField(DECK, "slides.3.data.0.vendas").text, null);
  assert.throws(() => applyField(DECK, "slides.1.kpis.0.label", "Receita"), (error) => error instanceof VisualEditError && error.reason === "unsupported");
  assert.throws(() => applyField(DECK, "slides.3.data.0.vendas", "1"), (error) => error.reason === "unsupported");
});

test("refuses fields that do not exist and paths it does not know", () => {
  assert.throws(() => inspectField(DECK, "slides.9.title"), (error) => error.reason === "not_found");
  assert.throws(() => inspectField(DECK, "slides.0.nope"), (error) => error.reason === "not_found");
  assert.throws(() => inspectField(DECK, "slides[0].title"), (error) => error.reason === "not_found");
  assert.throws(() => inspectField(DECK, "title"), (error) => error.reason === "not_found");
  assert.throws(() => inspectField("export const x = 1", "slides.0.title"), (error) => error.reason === "not_found");
});

test("treats a field that a later spread, computed key or method may override as code", () => {
  const deck = (extra) => `export default defineDeck({ title: "D", slides: [{ layout: "cover", title: "A", ${extra} }] })\n`;

  for (const extra of ["...over", '["title"]: "B"', "title() { return 'C' }"]) {
    assert.equal(inspectField(deck(extra), "slides.0.title").text, null, extra);
    assert.throws(() => applyField(deck(extra), "slides.0.title", "N"), (error) => error.reason === "unsupported", extra);
  }
  assert.equal(inspectField(deck("subtitle: \"S\""), "slides.0.title").text, "A");
});

test("reads column keys with underscores and keeps the picked field in a long slide's snippet", () => {
  const rows = Array.from({ length: 80 }, (_, index) => `        { loja_nome: "Loja ${index}" },`).join("\n");
  const source = `export default defineDeck({\n  title: "D",\n  slides: [\n    {\n      layout: "table",\n      title: "T",\n      data: [\n${rows}\n      ],\n    },\n  ],\n})\n`;
  const field = inspectField(source, "slides.0.data.75.loja_nome");

  assert.equal(field.text, "Loja 75");
  assert.match(field.snippet, /Loja 75/);
});
