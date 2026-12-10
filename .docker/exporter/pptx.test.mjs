import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import JSZip from "jszip";
import { contract } from "./contract.mjs";
import { buildPptx, THEME_COLORS, VALUE_SIZES } from "./pptx.mjs";

const palette = {
  background: "FFFFFF",
  foreground: "1A1A1A",
  "muted-foreground": "666666",
  border: "E5E5E5",
  card: "FFFFFF",
  "chart-1": "E3001B",
  "chart-2": "1F6FEB",
  "chart-3": "2DA44E",
  "chart-4": "BF8700",
  "chart-5": "8250DF",
  "pf-brand": "E3001B",
  "pf-brand-tint": "FDECEE",
  "pf-brand-line": "F5B5BD",
  "pf-green-strong": "1A7F37",
  "pf-danger-texto": "B3001B",
  "pf-danger-bg": "FDECEE",
};

const PNG = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==";

// The page's real export of one slide of every layout (deckExport() in the template, whose test keeps
// this file in step).
const deck = JSON.parse(readFileSync(new URL("../../resources/deck-template/src/deck/export-fixture.json", import.meta.url), "utf8"));
const at = (layout) => deck.slides.findIndex((slide) => slide.layout === layout) + 1;
const custom = at("custom") - 1;

async function open(buffer) {
  const zip = await JSZip.loadAsync(buffer);
  const read = (name) => zip.file(name)?.async("string");
  return { zip, read };
}

test("writes editable text, native charts with their data and the notes", async () => {
  const { zip, read } = await open(await buildPptx(deck, palette, { wordmark: { data: PNG, width: 100, height: 20 }, shots: { [custom]: PNG } }));

  const slides = Object.keys(zip.files).filter((name) => /^ppt\/slides\/slide\d+\.xml$/.test(name));
  assert.equal(slides.length, deck.slides.length);

  assert.match(await read(`ppt/slides/slide${at("cover")}.xml`), /Resultado semanal/);
  const numbers = await read(`ppt/slides/slide${at("numbers")}.xml`);
  assert.match(numbers, /R\$\u00a0850/);
  assert.match(numbers, /12,5%/);
  const table = await read(`ppt/slides/slide${at("table")}.xml`);
  assert.match(table, /R\$\u00a0850,50/);
  assert.match(table, /Lojas \(1\/2\)/);
  assert.match(table, /Dados de 09\/12\/2026/);

  const charts = await Promise.all(Object.keys(zip.files).filter((name) => /^ppt\/charts\/chart\d+\.xml$/.test(name)).sort().map(read));
  assert.equal(charts.length, 5);
  assert.ok(charts.some((xml) => /<c:barChart>/.test(xml) && /<c:v>seg<\/c:v>/.test(xml) && /<c:v>12<\/c:v>/.test(xml)));
  assert.ok(charts.some((xml) => /<c:doughnutChart>/.test(xml)));
  assert.ok(charts.some((xml) => /<c:pieChart>/.test(xml)));
  assert.ok(charts.some((xml) => /<c:areaChart>/.test(xml)));
  // A percent axis keeps one decimal, as on screen.
  assert.ok(charts.some((xml) => /<c:lineChart>/.test(xml) && /formatCode="0\.0%"/.test(xml)));
  // The chart's data travels inside, as an embedded workbook PowerPoint edits.
  assert.ok(Object.keys(zip.files).some((name) => /^ppt\/embeddings\/.*\.xlsx$/.test(name)));

  const notes = await Promise.all(Object.keys(zip.files).filter((name) => /^ppt\/notesSlides\/.*\.xml$/.test(name)).map(read));
  assert.ok(notes.some((xml) => xml.includes("Começar pelo Centro")));

  // The custom slide is its picture, with no text drawn over it.
  const picture = await read(`ppt/slides/slide${custom + 1}.xml`);
  assert.match(picture, /<p:pic>/);
  assert.doesNotMatch(picture, /Mapa<\/a:t>/);
});

test("draws with colors the deck's theme defines", () => {
  // A deck's index.css and design-tokens.css are the app template's, replaced on every build.
  const css = ["index.css", "design-tokens.css"].map((file) => readFileSync(new URL(`../../resources/project-template/src/${file}`, import.meta.url), "utf8")).join("\n");
  for (const name of THEME_COLORS) assert.match(css, new RegExp(`--${name}:`), name);
});

test("has a value size for every number of indicators a slide may show", () => {
  assert.equal(VALUE_SIZES.length, contract.limits.kpis);
});

test("fails on a layout or a chart it does not know instead of drawing an empty slide", async () => {
  await assert.rejects(buildPptx({ ...deck, slides: [{ layout: "timeline", title: "Marcos" }] }, palette), { code: contract.export.errors.unsupportedDeck });
  await assert.rejects(buildPptx({ ...deck, slides: [{ layout: "chart", chart: "radar", title: "Radar", x: "a", series: [], data: [] }] }, palette), { code: contract.export.errors.unsupportedDeck });
});

