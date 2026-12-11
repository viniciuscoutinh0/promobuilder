import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import JSZip from "jszip";
import { contract } from "./contract.mjs";
import { buildPptx, TONE_COLORS } from "./pptx.mjs";

// A distinct color per variable and background, so a test can tell which background drew a slide.
const BACKGROUNDS = { claro: "F2F2F2", escuro: "000000", vermelho: "C10000" };
const palettes = Object.fromEntries(
  contract.tones.map((tone, t) => [tone, Object.fromEntries(TONE_COLORS.map((name, i) => [name, name === "background" ? BACKGROUNDS[tone] : `${t}${String(i).padStart(5, "0")}`]))]),
);

const PNG = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==";
const wordmarks = { red: { data: PNG, width: 100, height: 15 }, white: { data: PNG, width: 100, height: 15 } };

// The page's real export of one slide of every layout (deckExport() in the template, whose test keeps
// this file in step).
const deck = JSON.parse(readFileSync(new URL("../../resources/deck-template/src/deck/export-fixture.json", import.meta.url), "utf8"));
const at = (layout) => deck.slides.findIndex((slide) => slide.layout === layout) + 1;
const custom = at("custom") - 1;

async function open(buffer) {
  const zip = await JSZip.loadAsync(buffer);
  const read = (name) => zip.file(name)?.async("string");
  return { zip, read, slide: (layout) => read(`ppt/slides/slide${at(layout)}.xml`) };
}

const build = () => buildPptx(deck, palettes, { wordmarks, shots: { [custom]: PNG } });

test("writes editable text, native charts with their data and the notes", async () => {
  const { zip, read, slide } = await open(await build());

  const slides = Object.keys(zip.files).filter((name) => /^ppt\/slides\/slide\d+\.xml$/.test(name));
  assert.equal(slides.length, deck.slides.length);

  assert.match(await slide("cover"), /Resultado semanal/);
  const numbers = await slide("numbers");
  assert.match(numbers, /R\$ 850/);
  assert.match(numbers, /12,5%/);
  const table = await slide("table");
  assert.match(table, /R\$ 850,50/);
  assert.match(table, /Lojas \(1\/2\)/);
  assert.match(table, /Promofarma · Resultado semanal · Dados de 09\/12\/2026 10:00/);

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

test("paints each slide with its own background", async () => {
  const { slide } = await open(await build());

  assert.match(await slide("cover"), /<p:bg><p:bgPr><a:solidFill><a:srgbClr val="C10000"/);
  assert.match(await slide("section"), /<p:bg><p:bgPr><a:solidFill><a:srgbClr val="000000"/);
  assert.match(await slide("bullets"), /<p:bg><p:bgPr><a:solidFill><a:srgbClr val="F2F2F2"/);
});

test("draws the seal, the corner shapes and the footer with the slide's number on every slide but the custom one", async () => {
  const { read } = await open(await build());
  const count = deck.slides.length;

  for (const [index, data] of deck.slides.entries()) {
    if (data.layout === "custom") continue;
    const xml = await read(`ppt/slides/slide${index + 1}.xml`);
    assert.match(xml, /<a:arcTo /, `quarter circle on slide ${index + 1}`);
    assert.match(xml, /prst="roundRect"/, `rounded square on slide ${index + 1}`);
    assert.match(xml, /descr="Promofarma"/, `seal on slide ${index + 1}`);
    assert.ok(xml.includes(`${index + 1} / ${count}`), `number on slide ${index + 1}`);
  }
});

test("writes the eyebrow, the highlight band and the new layouts as editable text", async () => {
  const { slide } = await open(await build());

  assert.match(await slide("cover"), /COMERCIAL · DEZEMBRO/);
  const section = await slide("section");
  assert.match(section, />01</);
  assert.match(section, /Apresentação: Ana/);
  const numbers = await slide("numbers");
  assert.match(numbers, /Meta do ano: 4%/);
  assert.match(numbers, /Meta R\$ 900 · 94%/);
  const cards = await slide("cards");
  for (const text of ["Pauta", "O que vamos ver hoje", ">01<", ">02<", "20 min", "IA na prática"]) assert.ok(cards.includes(text), text);
  const steps = await slide("steps");
  for (const text of ["37,2%", "≈ +5%", "Efeito nos preços", "Em andamento: preços por canal"]) assert.ok(steps.includes(text), text);
  const stats = await slide("stats");
  for (const text of ["14/12", "início da nova escala", "+4%"]) assert.ok(stats.includes(text), text);
  const tags = await slide("tags");
  for (const text of [">7<", "das 6h às 24h", ">18<", ">29<"]) assert.ok(tags.includes(text), text);
});

test("draws with colors every background defines", () => {
  const css = readFileSync(new URL("../../resources/deck-template/src/deck/tones.css", import.meta.url), "utf8");
  for (const tone of contract.tones) {
    const block = css.match(new RegExp(`\\[data-tone="${tone}"\\] \\{([^}]*)\\}`))?.[1] ?? "";
    for (const name of TONE_COLORS) assert.match(block, new RegExp(`--${name}:`), `${tone} ${name}`);
  }
});

test("fails on a layout, a chart or a background it does not know instead of drawing an empty slide", async () => {
  const fails = (slide) => assert.rejects(buildPptx({ ...deck, slides: [{ tone: "claro", ...slide }] }, palettes), { code: contract.export.errors.unsupportedDeck });
  await fails({ layout: "timeline", title: "Marcos" });
  await fails({ layout: "chart", chart: "radar", title: "Radar", x: "a", series: [], data: [] });
  await fails({ layout: "closing", title: "Fim", tone: "azul" });
});

test("refuses a deck beyond the contract's limits before drawing it", async () => {
  const fails = (bad) => assert.rejects(buildPptx(bad, palettes), { code: contract.export.errors.unsupportedDeck });
  const numbers = deck.slides.find((slide) => slide.layout === "numbers");
  await fails({ ...deck, slides: [{ ...numbers, perRow: 1e8 }] });
  await fails({ ...deck, slides: Array.from({ length: contract.limits.slides + 1 }, () => deck.slides[0]) });
});

test("fits a full page of table rows, its caption and its highlight above the footer", async () => {
  const columns = [{ key: "loja", label: "Loja", align: "left" }];
  const cells = Array.from({ length: contract.limits.tableRows }, (_, i) => [`Loja ${i + 1}`]);
  // As the page hands over a full page (look.ts tableRows): compact rows.
  const table = { layout: "table", tone: "claro", hero: false, wordmark: "white", title: "Lojas", columns, cells, rowHeight: contract.table.compactRowHeight, compact: true, caption: "Fonte: vendas", highlight: "Centro lidera" };
  const { zip } = await open(await buildPptx({ ...deck, slides: [table] }, palettes, { wordmarks }));
  const xml = await zip.file("ppt/slides/slide1.xml").async("string");

  const frame = xml.match(/<p:graphicFrame>[\s\S]*?<a:off x="\d+" y="(\d+)"\/>[\s\S]*?<a:tbl>([\s\S]*?)<\/a:tbl>/);
  const rowsHeight = [...frame[2].matchAll(/<a:tr h="(\d+)"/g)].reduce((sum, [, h]) => sum + Number(h), 0);
  const tableBottom = (Number(frame[1]) + rowsHeight) / 9525;
  // Under the table: the caption and the band, then the footer at 648 px.
  assert.ok(tableBottom + 16 + 24 + 28 + 48 <= 648, `table ends at ${Math.round(tableBottom)} px`);
});
