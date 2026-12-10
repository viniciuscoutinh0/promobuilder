// Builds the editable .pptx of a deck from the data the export view hands over (ADR 0016): text
// stays text, the chart kinds become native charts with their data inside, and a custom slide
// comes as the picture the exporter took of it. Pure: no browser, no network.
import PptxGenJS from "pptxgenjs";
import { contract } from "./contract.mjs";
import { unsupported } from "./errors.mjs";

// The slide's CSS pixels to inches: PowerPoint counts 96 px per inch.
const PX = 1 / 96;
const W = contract.slide.width * PX;
const H = contract.slide.height * PX;
const PAD_X = 64 * PX;
const TOP = 56 * PX;
const FOOTER_H = 64 * PX;
const BODY_BOTTOM = H - FOOTER_H;
const CONTENT_W = W - 2 * PAD_X;
// CSS pixels to points.
const pt = (px) => px * 0.75;

// Font size of an indicator's value by how many sit side by side, up to the contract's limit: a
// little under the screen, since where Geist is not installed (the person's PowerPoint) the
// fallback font is wider.
export const VALUE_SIZES = [64, 60, 48, 40];
const FONT = "Geist";

const CHART_COLORS = Array.from({ length: contract.limits.chartColors }, (_, index) => `chart-${index + 1}`);

/** The CSS variables of the deck's theme the slides are drawn with, read from the page (render.mjs). */
export const THEME_COLORS = [
  "background",
  "foreground",
  "muted-foreground",
  "border",
  "card",
  ...CHART_COLORS,
  "pf-brand",
  "pf-brand-tint",
  "pf-brand-line",
  "pf-green-strong",
  "pf-danger-texto",
  "pf-danger-bg",
];

// The template's chart kinds (ChartKind in types.ts) as pptxgenjs names them.
const CHART_TYPES = { bar: "bar", line: "line", area: "area", pie: "pie", donut: "doughnut" };

// Chart values in Excel's notation. A percent keeps one decimal as on screen; money and plain
// numbers show no decimals, and the axes are not shortened ("R$ 48,2 mi" on screen).
const NUMBER_FORMATS = { currency: '"R$" #,##0', percent: "0.0%", number: "#,##0" };

/**
 * @param {object} deck what window.__PB_DECK_EXPORT__ holds
 * @param {Record<string, string>} palette CSS colors of the deck's theme as hex without "#"
 * @param {{ wordmark?: {data: string, width: number, height: number}, images?: Record<number, {data: string, width: number, height: number}>, shots?: Record<number, string> }} pictures
 * @returns {Promise<Buffer>}
 */
export async function buildPptx(deck, palette, pictures = {}) {
  const pptx = new PptxGenJS();
  pptx.layout = "LAYOUT_WIDE";
  pptx.title = deck.title;
  pptx.company = "Promofarma";
  pptx.theme = { headFontFace: FONT, bodyFontFace: FONT };

  const count = deck.slides.length;
  const chartColors = CHART_COLORS.map((name) => palette[name]);

  deck.slides.forEach((data, index) => {
    const slide = pptx.addSlide();
    slide.background = { color: palette.background };
    if (data.notes) slide.addNotes(data.notes);

    if (data.layout === "custom") {
      const shot = pictures.shots?.[index];
      if (!shot) throw new Error(`custom slide ${index + 1} has no picture`);
      // The picture already holds the footer.
      slide.addImage({ data: shot, x: 0, y: 0, w: W, h: H, altText: data.title ?? `Slide ${index + 1}` });
      return;
    }

    const layout = Object.hasOwn(LAYOUTS, data.layout) ? LAYOUTS[data.layout] : undefined;
    if (!layout) throw unsupported(`slide ${index + 1} has the unknown layout "${data.layout}"`);
    layout(slide, data, { palette, chartColors, pictures, index });
    footer(slide, deck, index, count, palette, data.layout === "cover" ? undefined : pictures.wordmark);
  });

  return pptx.write({ outputType: "nodebuffer" });
}

function footer(slide, deck, index, count, palette, wordmark) {
  const y = BODY_BOTTOM;
  if (wordmark) {
    const h = 20 * PX;
    slide.addImage({ data: wordmark.data, x: PAD_X, y: y + (FOOTER_H - h) / 2, h, w: (h * wordmark.width) / wordmark.height, altText: "Promofarma" });
  }
  slide.addText(
    [
      { text: deck.dataDate, options: { breakLine: false } },
      { text: `      ${index + 1} / ${count}` },
    ],
    { x: W / 2, y, w: W / 2 - PAD_X, h: FOOTER_H, align: "right", valign: "middle", fontFace: FONT, fontSize: pt(14), color: palette["muted-foreground"] },
  );
}

function title(slide, text, palette, extra = {}) {
  slide.addText(text, {
    x: PAD_X,
    y: TOP,
    w: CONTENT_W,
    h: 1.2,
    fontFace: FONT,
    fontSize: pt(48),
    bold: true,
    color: palette.foreground,
    valign: "top",
    fit: "shrink",
    margin: 0,
    ...extra,
  });
  return TOP + 1.2 + 0.35;
}

function caption(slide, text, palette) {
  if (!text) return;
  slide.addText(text, { x: PAD_X, y: BODY_BOTTOM - 0.55, w: CONTENT_W, h: 0.5, fontFace: FONT, fontSize: pt(16), color: palette["muted-foreground"], valign: "bottom", margin: 0 });
}

function bulletRuns(bullets, palette, size = 28) {
  return bullets.map((text) => ({ text, options: { bullet: { indent: 24 }, breakLine: true, fontSize: pt(size), color: palette.foreground, paraSpaceAfter: 10 } }));
}

/** Text of one side of "two-columns" and "comparison", top to bottom. */
function side(slide, data, box, palette, accent) {
  const runs = [];
  if (data.heading) runs.push({ text: data.heading, options: { bold: true, fontSize: pt(28), color: accent ?? palette.foreground, breakLine: true, paraSpaceAfter: 8 } });
  if (data.value) runs.push({ text: data.value, options: { bold: true, fontFace: FONT, fontSize: pt(56), color: palette.foreground, breakLine: true, paraSpaceAfter: 8 } });
  if (data.text) runs.push({ text: data.text, options: { fontSize: pt(24), color: palette["muted-foreground"], breakLine: true, paraSpaceAfter: 8 } });
  if (data.bullets?.length) runs.push(...bulletRuns(data.bullets, palette, 24));
  if (runs.length === 0) return;
  // pptxgenjs measures text margins in points.
  slide.addText(runs, { ...box, fontFace: FONT, valign: "top", fit: "shrink", margin: 18 });
}

const LAYOUTS = {
  cover(slide, data, { palette, pictures }) {
    if (pictures.wordmark) {
      const h = 40 * PX;
      slide.addImage({ data: pictures.wordmark.data, x: PAD_X, y: TOP, h, w: (h * pictures.wordmark.width) / pictures.wordmark.height, altText: "Promofarma" });
    }
    slide.addText(data.title, { x: PAD_X, y: 2.2, w: CONTENT_W, h: 2, fontFace: FONT, fontSize: pt(72), bold: true, color: palette.foreground, valign: "bottom", fit: "shrink", margin: 0 });
    if (data.subtitle) slide.addText(data.subtitle, { x: PAD_X, y: 4.3, w: CONTENT_W, h: 1, fontFace: FONT, fontSize: pt(30), color: palette["muted-foreground"], valign: "top", margin: 0 });
    const meta = [data.author, data.date].filter(Boolean).join(" · ");
    if (meta) slide.addText(meta, { x: PAD_X, y: 5.6, w: CONTENT_W, h: 0.5, fontFace: FONT, fontSize: pt(20), color: palette["muted-foreground"], margin: 0 });
  },

  section(slide, data, { palette }) {
    if (data.number !== undefined) slide.addText(String(data.number).padStart(2, "0"), { x: PAD_X, y: 1.6, w: CONTENT_W, h: 1, fontFace: FONT, fontSize: pt(72), bold: true, color: palette["pf-brand"], margin: 0 });
    slide.addText(data.title, { x: PAD_X, y: 2.7, w: CONTENT_W, h: 1.6, fontFace: FONT, fontSize: pt(60), bold: true, color: palette.foreground, valign: "top", fit: "shrink", margin: 0 });
    if (data.subtitle) slide.addText(data.subtitle, { x: PAD_X, y: 4.4, w: CONTENT_W, h: 1, fontFace: FONT, fontSize: pt(28), color: palette["muted-foreground"], valign: "top", margin: 0 });
  },

  bullets(slide, data, { palette }) {
    const y = title(slide, data.title, palette);
    slide.addText(bulletRuns(data.bullets, palette), { x: PAD_X, y, w: CONTENT_W, h: BODY_BOTTOM - y - 0.2, fontFace: FONT, valign: "top", fit: "shrink", margin: 0 });
  },

  numbers(slide, data, { palette }) {
    const y = title(slide, data.title, palette);
    const { kpis } = data;
    const gap = 0.3;
    const w = (CONTENT_W - gap * (kpis.length - 1)) / Math.max(kpis.length, 1);
    const h = Math.min(2.6, BODY_BOTTOM - y - 0.8);
    const valueSize = VALUE_SIZES[kpis.length - 1];
    kpis.forEach((kpi, i) => {
      const x = PAD_X + i * (w + gap);
      slide.addShape("rect", { x, y, w, h, fill: { color: palette.card }, line: { color: palette.border, width: 1 } });
      const runs = [
        { text: kpi.label, options: { fontSize: pt(22), color: palette["muted-foreground"], breakLine: true, paraSpaceAfter: 6 } },
        { text: kpi.text, options: { fontFace: FONT, fontSize: pt(valueSize), bold: true, color: palette.foreground, breakLine: true, paraSpaceAfter: 6 } },
      ];
      if (kpi.deltaText) {
        const color = kpi.good === null ? palette["muted-foreground"] : kpi.good ? palette["pf-green-strong"] : palette["pf-danger-texto"];
        runs.push({ text: kpi.deltaText, options: { fontSize: pt(22), bold: true, color } });
        if (kpi.deltaLabel) runs.push({ text: ` ${kpi.deltaLabel}`, options: { fontSize: pt(20), color: palette["muted-foreground"] } });
      }
      slide.addText(runs, { x, y, w, h, fontFace: FONT, valign: "middle", fit: "shrink", margin: 16 });
    });
    caption(slide, data.caption, palette);
  },

  chart(slide, data, { palette, chartColors }) {
    const y = title(slide, data.title, palette);
    const type = Object.hasOwn(CHART_TYPES, data.chart) ? CHART_TYPES[data.chart] : undefined;
    if (!type) throw unsupported(`chart "${data.chart}" of "${data.title}" is not a known kind`);
    const round = data.chart === "pie" || data.chart === "donut";
    const series = round ? data.series.slice(0, 1) : data.series;
    const labels = data.data.map((row) => String(row[data.x] ?? ""));
    const chartData = series.map((s) => ({ name: s.label, labels, values: data.data.map((row) => Number(row[s.key]) || 0) }));
    const formatCode = NUMBER_FORMATS[data.format ?? "number"];
    const bottom = data.caption ? BODY_BOTTOM - 0.6 : BODY_BOTTOM - 0.1;
    slide.addChart(type, chartData, {
      x: PAD_X,
      y,
      w: CONTENT_W,
      h: bottom - y,
      chartColors: round ? chartColors : chartColors.slice(0, series.length),
      showLegend: round || series.length > 1,
      legendPos: "b",
      legendFontFace: FONT,
      legendFontSize: pt(16),
      legendColor: palette["muted-foreground"],
      catAxisLabelColor: palette["muted-foreground"],
      catAxisLabelFontFace: FONT,
      catAxisLabelFontSize: pt(16),
      valAxisLabelColor: palette["muted-foreground"],
      valAxisLabelFontFace: FONT,
      valAxisLabelFontSize: pt(16),
      valAxisLabelFormatCode: formatCode,
      // Like the screen: bars and areas grow from zero.
      ...(round || data.chart === "line" ? {} : { valAxisMinVal: 0 }),
      valGridLine: { color: palette.border, size: 1 },
      catGridLine: { style: "none" },
      lineSize: 3,
      lineDataSymbol: "none",
      barGapWidthPct: 60,
      holeSize: 60,
      showPercent: round,
      dataLabelColor: palette.foreground,
      dataLabelFormatCode: round ? "0%" : formatCode,
    });
    caption(slide, data.caption, palette);
  },

  table(slide, data, { palette }) {
    const pageText = data.page ? ` (${data.page.index}/${data.page.count})` : "";
    const y = title(slide, `${data.title}${pageText}`, palette);
    const header = data.columns.map((column) => ({
      text: column.label,
      options: { bold: true, color: palette["muted-foreground"], align: column.align, border: [{ type: "none" }, { type: "none" }, { pt: 1, color: palette.border }, { type: "none" }] },
    }));
    const rows = data.cells.map((cells) =>
      cells.map((text, i) => ({ text, options: { color: palette.foreground, align: data.columns[i].align, border: [{ type: "none" }, { type: "none" }, { pt: 0.5, color: palette.border }, { type: "none" }] } })),
    );
    slide.addTable([header, ...rows], { x: PAD_X, y, w: CONTENT_W, fontFace: FONT, fontSize: pt(20), rowH: 0.38, valign: "middle", margin: [2, 6, 2, 6] });
    caption(slide, data.caption, palette);
  },

  "two-columns"(slide, data, { palette }) {
    const y = title(slide, data.title, palette);
    const gap = 0.4;
    const w = (CONTENT_W - gap) / 2;
    const h = BODY_BOTTOM - y - 0.2;
    side(slide, data.left, { x: PAD_X, y, w, h }, palette);
    side(slide, data.right, { x: PAD_X + w + gap, y, w, h }, palette);
  },

  comparison(slide, data, { palette }) {
    const y = title(slide, data.title, palette);
    const gap = 0.4;
    const w = (CONTENT_W - gap) / 2;
    const h = BODY_BOTTOM - y - 0.2;
    slide.addShape("rect", { x: PAD_X, y, w, h, fill: { color: palette.card }, line: { color: palette.border, width: 1 } });
    slide.addShape("rect", { x: PAD_X + w + gap, y, w, h, fill: { color: palette["pf-brand-tint"] }, line: { color: palette["pf-brand-line"], width: 1 } });
    side(slide, data.before, { x: PAD_X, y, w, h }, palette, palette["muted-foreground"]);
    side(slide, data.after, { x: PAD_X + w + gap, y, w, h }, palette, palette["pf-brand"]);
  },

  image(slide, data, { palette, pictures, index }) {
    const y = title(slide, data.title, palette);
    const gap = 0.4;
    const w = (CONTENT_W - gap) / 2;
    const h = BODY_BOTTOM - y - 0.2;
    const imageLeft = (data.imageSide ?? "left") === "left";
    const picture = pictures.images?.[index];
    if (picture) {
      const scale = Math.min(w / picture.width, h / picture.height);
      const pw = picture.width * scale;
      const ph = picture.height * scale;
      const x = imageLeft ? PAD_X : PAD_X + w + gap;
      slide.addImage({ data: picture.data, x: x + (w - pw) / 2, y: y + (h - ph) / 2, w: pw, h: ph, altText: data.alt });
    }
    side(slide, { text: data.text, bullets: data.bullets }, { x: imageLeft ? PAD_X + w + gap : PAD_X, y, w, h }, palette);
  },

  quote(slide, data, { palette }) {
    slide.addText(`“${data.quote}”`, { x: PAD_X + 0.6, y: 1.2, w: CONTENT_W - 1.2, h: 3.6, fontFace: FONT, fontSize: pt(48), bold: true, color: palette.foreground, valign: "bottom", fit: "shrink", margin: 0 });
    const by = [data.author, data.role].filter(Boolean).join(" · ");
    if (by) slide.addText(by, { x: PAD_X + 0.6, y: 5, w: CONTENT_W - 1.2, h: 0.6, fontFace: FONT, fontSize: pt(24), color: palette["muted-foreground"], margin: 0 });
  },

  closing(slide, data, { palette }) {
    slide.addText(data.title, { x: PAD_X, y: 2.2, w: CONTENT_W, h: 1.6, fontFace: FONT, fontSize: pt(72), bold: true, color: palette.foreground, align: "center", valign: "bottom", fit: "shrink", margin: 0 });
    if (data.subtitle) slide.addText(data.subtitle, { x: PAD_X, y: 3.9, w: CONTENT_W, h: 0.9, fontFace: FONT, fontSize: pt(28), color: palette["muted-foreground"], align: "center", margin: 0 });
    if (data.contact) slide.addText(data.contact, { x: PAD_X, y: 4.9, w: CONTENT_W, h: 0.6, fontFace: FONT, fontSize: pt(22), color: palette["pf-brand"], align: "center", margin: 0 });
  },

  error(slide, data, { palette }) {
    const y = title(slide, data.title, palette);
    slide.addText(data.message, { x: PAD_X, y, w: CONTENT_W, h: 1.4, fontFace: FONT, fontSize: pt(24), color: palette["pf-danger-texto"], fill: { color: palette["pf-danger-bg"] }, valign: "middle", margin: 20 });
  },
};
