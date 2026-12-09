// Pure logic: node --test pptx.test.mjs
import assert from "node:assert/strict";
import { test } from "node:test";
import JSZip from "jszip";
import { buildPptx } from "./pptx.mjs";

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

const deck = {
  title: "Resultado semanal",
  theme: "claro",
  dataDate: "Dados de 09/12/2026 às 10:00",
  slides: [
    { layout: "cover", title: "Resultado semanal", subtitle: "Lojas físicas" },
    { layout: "numbers", title: "Números da semana", kpis: [{ label: "Venda", value: 1250000, text: "R$ 1,3 mi", deltaText: "+5%", good: true }] },
    { layout: "chart", title: "Venda por dia", chart: "bar", x: "dia", series: [{ key: "venda", label: "Venda" }], format: "currency", data: [{ dia: "seg", venda: 10 }, { dia: "ter", venda: 12 }] },
    { layout: "chart", title: "Por canal", chart: "donut", x: "canal", series: [{ key: "pedidos", label: "Pedidos" }], data: [{ canal: "App", pedidos: 3 }, { canal: "Site", pedidos: 5 }] },
    { layout: "table", title: "Lojas", columns: [{ key: "loja", label: "Loja" }, { key: "venda", label: "Venda", format: "currency" }], data: [], cells: [["Centro", "R$ 850,50"]], notes: "Começar pelo Centro" },
    { layout: "custom", title: "Mapa" },
  ],
};

async function open(buffer) {
  const zip = await JSZip.loadAsync(buffer);
  const read = (name) => zip.file(name)?.async("string");
  return { zip, read };
}

test("writes editable text, native charts with their data and the notes", async () => {
  const { zip, read } = await open(await buildPptx(deck, palette, { wordmark: { data: PNG, width: 100, height: 20 }, shots: { 5: PNG } }));

  const slides = Object.keys(zip.files).filter((name) => /^ppt\/slides\/slide\d+\.xml$/.test(name));
  assert.equal(slides.length, 6);

  assert.match(await read("ppt/slides/slide1.xml"), /Resultado semanal/);
  assert.match(await read("ppt/slides/slide2.xml"), /R\$ 1,3 mi/);
  assert.match(await read("ppt/slides/slide5.xml"), /R\$ 850,50/);
  assert.match(await read("ppt/slides/slide5.xml"), /Dados de 09\/12\/2026/);

  const charts = Object.keys(zip.files).filter((name) => /^ppt\/charts\/chart\d+\.xml$/.test(name)).sort();
  assert.equal(charts.length, 2);
  const bar = await read(charts[0]);
  assert.match(bar, /<c:barChart>/);
  assert.match(bar, /<c:v>seg<\/c:v>/);
  assert.match(bar, /<c:v>12<\/c:v>/);
  assert.match(await read(charts[1]), /<c:doughnutChart>/);
  // The chart's data travels inside, as an embedded workbook PowerPoint edits.
  assert.ok(Object.keys(zip.files).some((name) => /^ppt\/embeddings\/.*\.xlsx$/.test(name)));

  const notes = await Promise.all(Object.keys(zip.files).filter((name) => /^ppt\/notesSlides\/.*\.xml$/.test(name)).map(read));
  assert.ok(notes.some((xml) => xml.includes("Começar pelo Centro")));

  // The custom slide is its picture, with no text drawn over it.
  const custom = await read("ppt/slides/slide6.xml");
  assert.match(custom, /<p:pic>/);
  assert.doesNotMatch(custom, /Mapa<\/a:t>/);
});
