// Builds the editable .pptx of a deck from the data the export view hands over (ADR 0016): text
// stays text, the chart kinds become native charts with their data inside, and a custom slide
// comes as the picture the exporter took of it. Each slide is drawn on its own background (tone),
// with the colors the page's tones.css gives that background. Pure: no browser, no network.
//
// Positions mirror the template's layouts (src/deck/frame.tsx and src/deck/layouts), in the slide's
// CSS pixels: change them together.
import PptxGenJS from "pptxgenjs";
import { contract } from "./contract.mjs";
import { unsupported } from "./errors.mjs";

// The slide's CSS pixels to inches: PowerPoint counts 96 px per inch.
const IN = (px) => px / 96;
// CSS pixels to points.
const pt = (px) => px * 0.75;

const W = contract.slide.width;
const H = contract.slide.height;
const PAD_X = 84;
const TOP = 112;
const BODY_BOTTOM = H - 72;
const CONTENT_W = W - 2 * PAD_X;
// Between a slide's blocks (heading, content, highlight band).
const GAP = 28;

// Font size of an indicator's value by how many sit side by side, up to the contract's limit.
export const VALUE_SIZES = [60, 60, 48, 40];
const FONT = "Geist";

const CHART_COLORS = Array.from({ length: contract.limits.chartColors }, (_, index) => `chart-${index + 1}`);

/** The CSS variables of each background (src/deck/tones.css) the slides are drawn with, read from the page (render.mjs). */
export const TONE_COLORS = [
  "background",
  "foreground",
  "muted-foreground",
  "card",
  "card-foreground",
  "border",
  "primary",
  ...CHART_COLORS,
  "deck-eyebrow",
  "deck-band",
  "deck-band-foreground",
  "deck-current",
  "deck-current-foreground",
  "deck-shape-1",
  "deck-shape-2",
  "deck-shape-3",
  "deck-logo",
  "deck-chip",
  "deck-good",
  "deck-bad",
  "deck-error",
  "deck-error-foreground",
];

// The template's chart kinds (ChartKind in types.ts) as pptxgenjs names them.
const CHART_TYPES = { bar: "bar", line: "line", area: "area", pie: "pie", donut: "doughnut" };

// Chart values in Excel's notation. A percent keeps one decimal as on screen; money and plain
// numbers show no decimals, and the axes are not shortened ("R$ 48,2 mi" on screen).
const NUMBER_FORMATS = { currency: '"R$" #,##0', percent: "0.0%", number: "#,##0" };

/**
 * @param {object} deck what window.__PB_DECK_EXPORT__ holds
 * @param {Record<string, Record<string, string>>} palettes by background, the CSS colors as hex without "#"
 * @param {{ wordmarks?: { red?: Picture, white?: Picture }, images?: Record<number, Picture>, shots?: Record<number, string> }} pictures
 * @typedef {{data: string, width: number, height: number}} Picture
 * @returns {Promise<Buffer>}
 */
export async function buildPptx(deck, palettes, pictures = {}) {
  const pptx = new PptxGenJS();
  pptx.layout = "LAYOUT_WIDE";
  pptx.title = deck.title;
  pptx.company = "Promofarma";
  pptx.theme = { headFontFace: FONT, bodyFontFace: FONT };

  const count = deck.slides.length;

  deck.slides.forEach((data, index) => {
    const palette = Object.hasOwn(palettes, data.tone) ? palettes[data.tone] : undefined;
    if (!palette) throw unsupported(`slide ${index + 1} has the unknown background "${data.tone}"`);
    const slide = pptx.addSlide();
    slide.background = { color: palette.background };
    if (data.notes) slide.addNotes(data.notes);

    if (data.layout === "custom") {
      const shot = pictures.shots?.[index];
      if (!shot) throw new Error(`custom slide ${index + 1} has no picture`);
      // The picture already holds the frame.
      slide.addImage({ data: shot, x: 0, y: 0, w: IN(W), h: IN(H), altText: data.title ?? `Slide ${index + 1}` });
      return;
    }

    const layout = Object.hasOwn(LAYOUTS, data.layout) ? LAYOUTS[data.layout] : undefined;
    if (!layout) throw unsupported(`slide ${index + 1} has the unknown layout "${data.layout}"`);
    const hero = data.layout === "cover" || data.layout === "closing";
    shapes(slide, palette, hero);
    seal(slide, data.tone, palette, pictures.wordmarks);
    const c = { slide, palette, pictures, index };
    const bottom = layout(c, data);
    if (data.highlight && bottom !== undefined) band(c, data.highlight, bottom + GAP, palette["deck-band"]);
    text(slide, `${deck.footer}    ${index + 1} / ${count}`, { x: PAD_X, y: BODY_BOTTOM, w: 900, h: 72, size: 14, color: palette.foreground, valign: "middle" });
  });

  return pptx.write({ outputType: "nodebuffer" });
}

/** A text box at CSS pixel positions, without padding, so it lines up with the shapes. */
function text(slide, value, { x, y, w, h, size, bold = false, color, align = "left", valign = "top", fit = true, ...rest }) {
  slide.addText(value, { x: IN(x), y: IN(y), w: IN(w), h: IN(h), fontFace: FONT, fontSize: pt(size), bold, color, align, valign, margin: 0, ...(fit ? { fit: "shrink" } : {}), ...rest });
}

/** A filled rounded rectangle, the cards of the layouts. */
function card(slide, { x, y, w, h, color, radius = 12 }) {
  slide.addShape("roundRect", { x: IN(x), y: IN(y), w: IN(w), h: IN(h), fill: { color }, line: { type: "none" }, rectRadius: IN(radius) });
}

/** The corner motif: a quarter circle in the bottom right corner and rounded squares beside it. */
function shapes(slide, palette, hero) {
  const { content, hero: big } = contract.slide.shapes;
  const set = hero ? big : content;
  const r = IN(set.circle);
  slide.addShape("custGeom", {
    x: IN(W - set.circle),
    y: IN(H - set.circle),
    w: r,
    h: r,
    fill: { color: palette["deck-shape-2"] },
    line: { type: "none" },
    points: [{ x: r, y: 0 }, { x: r, y: r }, { x: 0, y: r }, { x: 0, y: r, curve: { type: "arc", wR: r, hR: r, stAng: 180, swAng: 90 } }, { close: true }],
  });
  set.squares.forEach((square, i) => {
    card(slide, { x: square.x, y: square.y, w: square.size, h: square.size, color: palette[i === 0 ? "deck-shape-1" : "deck-shape-3"], radius: square.size / 4 });
  });
}

/** The Promofarma seal at the top: white logo on red, or red logo on white over a red slide. */
function seal(slide, tone, palette, wordmarks = {}) {
  const logo = tone === "vermelho" ? wordmarks.red : wordmarks.white;
  const h = 20;
  const w = logo ? (h * logo.width) / logo.height : 130;
  card(slide, { x: PAD_X, y: 40, w: w + 28, h: 40, color: palette["deck-logo"], radius: 8 });
  if (logo) slide.addImage({ data: logo.data, x: IN(PAD_X + 14), y: IN(50), w: IN(w), h: IN(h), altText: "Promofarma" });
}

/** A short line in capitals above a title. */
function eyebrow(slide, value, y, palette) {
  text(slide, value.toLocaleUpperCase("pt-BR"), { x: PAD_X, y, w: 900, h: 20, size: 13, bold: true, color: palette["deck-eyebrow"], charSpacing: 2, fit: false });
}

/** The eyebrow and title of a content slide; returns where the content starts. */
function heading({ slide, palette }, data, title = data.title) {
  let y = TOP;
  if (data.eyebrow) {
    eyebrow(slide, data.eyebrow, y, palette);
    y += 28;
  }
  text(slide, title, { x: PAD_X, y, w: CONTENT_W, h: 56, size: 42, bold: true, color: palette.foreground, valign: "middle" });
  return y + 56 + GAP;
}

/** A label in a filled rounded box sized to its text: the highlight band, the section's tag. */
function band({ slide, palette }, value, y, color, maxW = CONTENT_W * 0.72) {
  // Geist bold at 18 px averages under 11 px a character. Past the widest band the text wraps, as on screen.
  const wide = value.length * 11 + 44;
  const w = Math.min(maxW, wide);
  const lines = Math.ceil(wide / maxW);
  slide.addText(value, {
    shape: "roundRect",
    rectRadius: IN(8),
    x: IN(PAD_X),
    y: IN(y),
    w: IN(w),
    h: IN(48 + (lines - 1) * 26),
    fill: { color },
    fontFace: FONT,
    fontSize: pt(18),
    bold: true,
    color: palette["deck-band-foreground"],
    valign: "middle",
    margin: [15, 15, 0, 0],
  });
}

function caption(slide, value, y, palette) {
  if (value) text(slide, value, { x: PAD_X, y, w: CONTENT_W, h: 24, size: 16, color: palette["muted-foreground"] });
}

function bulletRuns(bullets, color, size) {
  return bullets.map((value) => ({ text: value, options: { bullet: { indent: 22 }, breakLine: true, fontSize: pt(size), color, paraSpaceAfter: 8 } }));
}

/** One side of "two-columns" and "comparison": a card with heading, number, text and bullets. */
function side({ slide, palette }, data, box, current = false) {
  const fg = current ? palette["deck-current-foreground"] : palette["card-foreground"];
  const muted = current ? fg : palette["muted-foreground"];
  card(slide, { ...box, color: current ? palette["deck-current"] : palette.card });
  const runs = [];
  if (data.heading) runs.push({ text: data.heading, options: { bold: true, fontSize: pt(24), color: fg, breakLine: true, paraSpaceAfter: 8 } });
  if (data.value) runs.push({ text: data.value, options: { bold: true, fontSize: pt(48), color: fg, breakLine: true, paraSpaceAfter: 8 } });
  if (data.text) runs.push({ text: data.text, options: { fontSize: pt(20), color: muted, breakLine: true, paraSpaceAfter: 8 } });
  if (data.bullets?.length) runs.push(...bulletRuns(data.bullets, fg, 20));
  if (runs.length > 0) slide.addText(runs, { x: IN(box.x), y: IN(box.y), w: IN(box.w), h: IN(box.h), fontFace: FONT, valign: "top", fit: "shrink", margin: pt(32) });
}

/** Room left for the content above the highlight band and the caption. */
const roomBelow = (data) => (data.highlight ? 48 + GAP : 0) + (data.caption ? 24 + 20 : 0);

const ordinal = (index) => String(index + 1).padStart(2, "0");

/** x of each of n columns of the content width, with the gap between them. */
function columns(n, gap = 16, x = PAD_X, width = CONTENT_W) {
  const w = (width - gap * (n - 1)) / n;
  return Array.from({ length: n }, (_, i) => ({ x: x + i * (w + gap), w }));
}

// Each layout draws its content and returns where it ends, for the highlight band under it.
const LAYOUTS = {
  cover({ slide, palette }, data) {
    if (data.eyebrow) eyebrow(slide, data.eyebrow, 236, palette);
    text(slide, data.title, { x: PAD_X, y: 264, w: 760, h: 150, size: 64, bold: true, color: palette.foreground });
    if (data.subtitle) text(slide, data.subtitle, { x: PAD_X, y: 430, w: 680, h: 64, size: 24, color: palette.foreground });
    const meta = [data.author, data.date].filter(Boolean).join(" · ");
    if (meta) text(slide, meta, { x: PAD_X, y: 506, w: 680, h: 28, size: 18, color: palette.foreground });
  },

  closing({ slide, palette }, data) {
    if (data.eyebrow) eyebrow(slide, data.eyebrow, 236, palette);
    text(slide, data.title, { x: PAD_X, y: 264, w: 760, h: 150, size: 64, bold: true, color: palette.foreground });
    if (data.subtitle) text(slide, data.subtitle, { x: PAD_X, y: 430, w: 680, h: 64, size: 24, color: palette.foreground });
    if (data.contact) text(slide, data.contact, { x: PAD_X, y: 506, w: 680, h: 28, size: 20, bold: true, color: palette.foreground });
  },

  section(c, data) {
    const { slide, palette } = c;
    if (data.eyebrow) eyebrow(slide, data.eyebrow, 200, palette);
    if (data.number !== undefined) text(slide, String(data.number).padStart(2, "0"), { x: PAD_X, y: 236, w: 400, h: 100, size: 96, bold: true, color: palette.primary, fit: false });
    text(slide, data.title, { x: PAD_X, y: 344, w: CONTENT_W, h: 70, size: 52, bold: true, color: palette.foreground });
    if (data.subtitle) text(slide, data.subtitle, { x: PAD_X, y: 424, w: CONTENT_W, h: 30, size: 20, color: palette.foreground });
    if (data.tag) band(c, data.tag, 478, palette["deck-band"]);
  },

  bullets(c, data) {
    const y = heading(c, data);
    const h = BODY_BOTTOM - y - roomBelow(data);
    c.slide.addText(bulletRuns(data.bullets, c.palette.foreground, 26), { x: IN(PAD_X), y: IN(y), w: IN(920), h: IN(h), fontFace: FONT, valign: "top", fit: "shrink", margin: 0 });
    return y + Math.min(h, data.bullets.length * 44);
  },

  numbers(c, data) {
    const { slide, palette } = c;
    const y = heading(c, data);
    const { kpis } = data;
    const h = 190;
    const valueSize = VALUE_SIZES[kpis.length - 1];
    columns(Math.max(kpis.length, kpis.length === 1 ? 2 : 1)).slice(0, kpis.length).forEach(({ x, w }, i) => {
      const kpi = kpis[i];
      card(slide, { x, y, w, h, color: palette.card });
      const tone = kpi.good === null ? palette["card-foreground"] : kpi.good ? palette["deck-good"] : palette["deck-bad"];
      const runs = [
        { text: kpi.label, options: { fontSize: pt(18), bold: true, color: palette["card-foreground"], breakLine: true, paraSpaceAfter: 6 } },
        { text: kpi.text, options: { fontSize: pt(valueSize), bold: true, color: kpi.good === false ? palette["deck-bad"] : palette["card-foreground"], breakLine: true, paraSpaceAfter: 6 } },
      ];
      if (kpi.deltaText) {
        runs.push({ text: kpi.deltaText, options: { fontSize: pt(16), bold: true, color: tone } });
        runs.push({ text: kpi.deltaLabel ? ` ${kpi.deltaLabel}` : "", options: { fontSize: pt(16), color: palette["muted-foreground"], breakLine: true } });
      }
      if (kpi.note) runs.push({ text: kpi.note, options: { fontSize: pt(16), color: palette["muted-foreground"] } });
      slide.addText(runs, { x: IN(x), y: IN(y), w: IN(w), h: IN(h), fontFace: FONT, valign: "top", fit: "shrink", margin: pt(24) });
    });
    caption(slide, data.caption, y + h + 20, palette);
    return y + h + (data.caption ? 44 : 0);
  },

  chart(c, data) {
    const { slide, palette } = c;
    const y = heading(c, data);
    const type = Object.hasOwn(CHART_TYPES, data.chart) ? CHART_TYPES[data.chart] : undefined;
    if (!type) throw unsupported(`chart "${data.chart}" of "${data.title}" is not a known kind`);
    const round = data.chart === "pie" || data.chart === "donut";
    const series = round ? data.series.slice(0, 1) : data.series;
    const labels = data.data.map((row) => String(row[data.x] ?? ""));
    const chartData = series.map((s) => ({ name: s.label, labels, values: data.data.map((row) => Number(row[s.key]) || 0) }));
    const formatCode = NUMBER_FORMATS[data.format ?? "number"];
    const chartColors = CHART_COLORS.map((name) => palette[name]);
    const bottom = BODY_BOTTOM - roomBelow(data);
    const labeled = data.chart === "bar" && data.data.length * series.length <= contract.limits.barLabels;
    slide.addChart(type, chartData, {
      x: IN(PAD_X),
      y: IN(y),
      w: IN(CONTENT_W),
      h: IN(bottom - y),
      chartColors: round ? chartColors : chartColors.slice(0, series.length),
      showLegend: round || series.length > 1,
      legendPos: "b",
      legendFontFace: FONT,
      legendFontSize: pt(14),
      legendColor: palette.foreground,
      catAxisLabelColor: palette["muted-foreground"],
      catAxisLabelFontFace: FONT,
      catAxisLabelFontSize: pt(14),
      catAxisLineShow: false,
      valAxisLabelColor: palette["muted-foreground"],
      valAxisLabelFontFace: FONT,
      valAxisLabelFontSize: pt(14),
      valAxisLabelFormatCode: formatCode,
      valAxisLineShow: false,
      // Like the screen: bars and areas grow from zero.
      ...(round || data.chart === "line" ? {} : { valAxisMinVal: 0 }),
      valGridLine: { color: palette.border, size: 1 },
      catGridLine: { style: "none" },
      lineSize: 3,
      lineDataSymbol: "none",
      barGapWidthPct: 60,
      holeSize: 60,
      showValue: labeled,
      dataLabelPosition: labeled ? "outEnd" : undefined,
      dataLabelFontFace: FONT,
      dataLabelFontSize: pt(12),
      showPercent: round,
      dataLabelColor: palette.foreground,
      dataLabelFormatCode: round ? "0%" : formatCode,
    });
    caption(slide, data.caption, bottom + 20, palette);
    return bottom + (data.caption ? 44 : 0);
  },

  table(c, data) {
    const { slide, palette } = c;
    const pageText = data.page ? ` (${data.page.index}/${data.page.count})` : "";
    const y = heading(c, data, `${data.title}${pageText}`);
    const none = { type: "none" };
    // Rows apart, as on screen: a border of the slide's background between them.
    const gapBorder = { pt: 4, color: palette.background };
    const header = data.columns.map((column) => ({
      text: column.label,
      options: { bold: true, color: palette.foreground, fontSize: pt(16), align: column.align, border: [none, none, gapBorder, none] },
    }));
    const rows = data.cells.map((cells) =>
      cells.map((value, i) => ({
        text: value,
        options: { color: palette["card-foreground"], bold: i === 0, fill: { color: palette.card }, align: data.columns[i].align, border: [gapBorder, none, gapBorder, none] },
      })),
    );
    // As on screen: shorter rows and smaller text on a long page, so it fits above the footer.
    const { rowHeight, compactRowHeight, compactFrom } = contract.table;
    const compact = rows.length >= compactFrom;
    const rowH = compact ? compactRowHeight : rowHeight;
    slide.addTable([header, ...rows], { x: IN(PAD_X), y: IN(y - 4), w: IN(CONTENT_W), fontFace: FONT, fontSize: pt(compact ? 15 : 18), rowH: IN(rowH), valign: "middle", margin: [0, IN(14), 0, IN(14)] });
    const end = y - 4 + rowH * (rows.length + 1);
    caption(slide, data.caption, end + 16, palette);
    return end + (data.caption ? 40 : 0);
  },

  "two-columns"(c, data) {
    const y = heading(c, data);
    const h = Math.min(300, BODY_BOTTOM - y - roomBelow(data));
    const [left, right] = columns(2, 24);
    side(c, data.left, { ...left, y, h });
    side(c, data.right, { ...right, y, h });
    return y + h;
  },

  comparison(c, data) {
    const y = heading(c, data);
    const h = Math.min(300, BODY_BOTTOM - y - roomBelow(data));
    const arrow = 48;
    const w = (CONTENT_W - arrow) / 2;
    side(c, data.before, { x: PAD_X, y, w, h });
    text(c.slide, "›", { x: PAD_X + w, y, w: arrow, h, size: 36, color: c.palette["muted-foreground"], align: "center", valign: "middle", fit: false });
    side(c, data.after, { x: PAD_X + w + arrow, y, w, h }, true);
    return y + h;
  },

  cards(c, data) {
    const { slide, palette } = c;
    let y = heading(c, data);
    if (data.text) {
      text(slide, data.text, { x: PAD_X, y: y - 12, w: 920, h: 56, size: 20, color: palette.foreground });
      y += 56;
    }
    const h = 214;
    columns(data.items.length).forEach(({ x, w }, i) => {
      const item = data.items[i];
      const current = data.current === i + 1;
      const fg = current ? palette["deck-current-foreground"] : palette["card-foreground"];
      card(slide, { x, y, w, h, color: current ? palette["deck-current"] : palette.card });
      text(slide, ordinal(i), { x: x + 24, y: y + 24, w: 80, h: 34, size: 32, bold: true, color: current ? fg : palette.primary, fit: false });
      if (item.meta) text(slide, item.meta, { x: x + w - 124, y: y + 30, w: 100, h: 24, size: 16, bold: true, color: current ? fg : palette["muted-foreground"], align: "right" });
      text(slide, item.title, { x: x + 24, y: y + 70, w: w - 48, h: 56, size: 22, bold: true, color: fg });
      if (item.text) text(slide, item.text, { x: x + 24, y: y + 128, w: w - 48, h: 68, size: 16, color: current ? fg : palette["muted-foreground"] });
    });
    return y + h;
  },

  steps(c, data) {
    const { slide, palette } = c;
    const y = heading(c, data);
    const h = 180;
    const arrow = 40;
    const n = data.steps.length;
    const w = (CONTENT_W - arrow * (n - 1)) / n;
    data.steps.forEach((step, i) => {
      const x = PAD_X + i * (w + arrow);
      const last = i === n - 1;
      const fg = last ? palette["deck-current-foreground"] : palette["card-foreground"];
      if (i > 0) text(slide, "›", { x: x - arrow, y, w: arrow, h, size: 28, color: palette["muted-foreground"], align: "center", valign: "middle", fit: false });
      card(slide, { x, y, w, h, color: last ? palette["deck-current"] : palette.card });
      text(slide, step.value, { x: x + 24, y: y + 22, w: w - 48, h: 56, size: 44, bold: true, color: i > 0 && !last ? palette.primary : fg });
      text(slide, step.label, { x: x + 24, y: y + 84, w: w - 48, h: 26, size: 18, bold: true, color: fg });
      if (step.text) text(slide, step.text, { x: x + 24, y: y + 114, w: w - 48, h: 48, size: 16, color: last ? fg : palette["muted-foreground"] });
    });
    return y + h;
  },

  stats(c, data) {
    const { slide, palette } = c;
    const y = heading(c, data);
    const gap = 16;
    const mainW = ((CONTENT_W - gap) * 3) / 8;
    const per = data.items.length > 2 ? 2 : 1;
    const rows = Math.ceil(data.items.length / per);
    const itemH = 120;
    const h = rows * itemH + (rows - 1) * gap;
    card(slide, { x: PAD_X, y, w: mainW, h, color: palette["deck-current"] });
    const fg = palette["deck-current-foreground"];
    text(slide, data.main.value, { x: PAD_X + 32, y: y + 32, w: mainW - 64, h: 80, size: 72, bold: true, color: fg });
    text(slide, data.main.label, { x: PAD_X + 32, y: y + 124, w: mainW - 64, h: Math.max(32, h - 156), size: 20, color: fg });
    const grid = columns(per, gap, PAD_X + mainW + gap, CONTENT_W - mainW - gap);
    data.items.forEach((item, i) => {
      const { x, w } = grid[i % per];
      const top = y + Math.floor(i / per) * (itemH + gap);
      card(slide, { x, y: top, w, h: itemH, color: palette.card });
      text(slide, item.value, { x: x + 24, y: top + 20, w: w - 48, h: 44, size: 40, bold: true, color: palette["card-foreground"] });
      text(slide, item.label, { x: x + 24, y: top + 70, w: w - 48, h: 40, size: 16, color: palette["muted-foreground"] });
    });
    return y + h;
  },

  tags(c, data) {
    const { slide, palette } = c;
    const y = heading(c, data);
    let bottom = y;
    columns(data.groups.length).forEach(({ x, w }, i) => {
      const group = data.groups[i];
      // The chips first, to know how tall the card gets.
      const chips = [];
      let cx = 0;
      let row = 0;
      for (const tag of group.tags) {
        const cw = Math.max(44, tag.length * 9 + 24);
        if (cx > 0 && cx + cw > w - 48) {
          cx = 0;
          row += 1;
        }
        chips.push({ tag, dx: cx, row, cw });
        cx += cw + 8;
      }
      const headerH = 48 + (group.text ? 48 : 0) + (group.label ? 28 : 0);
      const h = 24 + headerH + (row + 1) * 40 + 16;
      card(slide, { x, y, w, h, color: palette.card });
      const runs = [];
      if (group.value) runs.push({ text: group.value, options: { fontSize: pt(40), bold: true, color: palette.primary } });
      runs.push({ text: group.value ? ` ${group.heading}` : group.heading, options: { fontSize: pt(20), bold: true, color: palette["card-foreground"] } });
      slide.addText(runs, { x: IN(x + 24), y: IN(y + 20), w: IN(w - 48), h: IN(48), fontFace: FONT, valign: "bottom", margin: 0 });
      let top = y + 72;
      if (group.text) {
        text(slide, group.text, { x: x + 24, y: top, w: w - 48, h: 44, size: 16, color: palette["muted-foreground"] });
        top += 48;
      }
      if (group.label) {
        text(slide, group.label, { x: x + 24, y: top + 4, w: w - 48, h: 20, size: 14, bold: true, color: palette["muted-foreground"] });
        top += 28;
      }
      for (const chip of chips) {
        slide.addText(chip.tag, {
          shape: "roundRect",
          rectRadius: IN(6),
          x: IN(x + 24 + chip.dx),
          y: IN(top + chip.row * 40),
          w: IN(chip.cw),
          h: IN(32),
          fill: { color: palette["deck-chip"] },
          fontFace: FONT,
          fontSize: pt(14),
          bold: true,
          color: palette["card-foreground"],
          align: "center",
          valign: "middle",
          margin: 0,
        });
      }
      bottom = Math.max(bottom, y + h);
    });
    return bottom;
  },

  image(c, data) {
    const { slide, palette, pictures, index } = c;
    const y = heading(c, data);
    const h = BODY_BOTTOM - y - roomBelow(data) - 24;
    const imageW = CONTENT_W * 0.48;
    const imageLeft = (data.imageSide ?? "left") === "left";
    const picture = pictures.images?.[index];
    const imageX = imageLeft ? PAD_X : PAD_X + CONTENT_W - imageW;
    if (picture) {
      // Covers its box, cropped like object-cover on screen.
      slide.addImage({ data: picture.data, x: IN(imageX), y: IN(y), w: IN(imageW), h: IN(h), altText: data.alt, sizing: { type: "cover", w: IN(imageW), h: IN(h) } });
    }
    const textX = imageLeft ? PAD_X + imageW + 40 : PAD_X;
    const runs = [];
    if (data.text) runs.push({ text: data.text, options: { fontSize: pt(24), color: palette["muted-foreground"], breakLine: true, paraSpaceAfter: 10 } });
    if (data.bullets?.length) runs.push(...bulletRuns(data.bullets, palette.foreground, 24));
    if (runs.length > 0) slide.addText(runs, { x: IN(textX), y: IN(y), w: IN(CONTENT_W - imageW - 40), h: IN(h), fontFace: FONT, valign: "middle", fit: "shrink", margin: 0 });
    return y + h;
  },

  quote({ slide, palette }, data) {
    if (data.eyebrow) eyebrow(slide, data.eyebrow, 200, palette);
    slide.addText(
      [
        { text: "“", options: { color: palette.primary } },
        { text: data.quote, options: { color: palette.foreground } },
        { text: "”", options: { color: palette.primary } },
      ],
      { x: IN(PAD_X), y: IN(232), w: IN(920), h: IN(220), fontFace: FONT, fontSize: pt(44), bold: true, valign: "top", fit: "shrink", margin: 0 },
    );
    const by = [data.author, data.role].filter(Boolean).join(" · ");
    if (by) text(slide, by, { x: PAD_X, y: 470, w: 920, h: 30, size: 20, color: palette.foreground });
  },

  error(c, data) {
    const y = heading(c, data);
    c.slide.addText(data.message, {
      shape: "roundRect",
      rectRadius: IN(12),
      x: IN(PAD_X),
      y: IN(y),
      w: IN(896),
      h: IN(120),
      fontFace: FONT,
      fontSize: pt(24),
      color: c.palette["deck-error-foreground"],
      fill: { color: c.palette["deck-error"] },
      valign: "middle",
      margin: pt(32),
    });
  },
};
