---
name: deck-layouts
description: Load before writing or changing slides in src/deck.ts. Explains the slide layouts, when to use each one, their fields and limits, and the speaker notes.
types: [deck]
---

# Slides and layouts

A presentation is data: `src/deck.ts` lists the slides, and the platform's layouts draw them in 16:9 with the Promofarma design, the footer (logo, data date, slide number), the presenter, the overview and the presenter window. You write only `src/deck.ts`, the data loaders in `src/data/` and their tests. Never edit `src/deck/*`, `src/App.tsx`, `src/main.tsx`, `src/lib/theme.ts`, `src/index.css` or `src/design-tokens.css`, and never create pages or routes: they are the platform's.

## The file
```ts
import { defineDeck } from "@/deck/types";
import { vendasPorSemana } from "@/data/vendas";

export default defineDeck({
  title: "Resultado de novembro",
  theme: "claro",
  slides: [
    { layout: "cover", title: "Resultado de novembro", subtitle: "Vendas das lojas contra a meta", date: "Dezembro de 2026" },
    { layout: "chart", title: "Vendas passaram a meta na semana 2", chart: "bar", x: "semana", series: [{ key: "vendas", label: "Vendas" }], format: "currency", data: vendasPorSemana, notes: "Destacar a semana 2." },
    { layout: "closing", title: "Obrigado" },
  ],
});
```
The types in `src/deck/types.ts` list every field; the type check fails on an unknown layout or a missing field. The build also fails a deck with more than 40 slides or an empty required text.

## Which layout
- `cover`: the first slide. `title`, optional `subtitle`, `author`, `date`.
- `section`: opens a part of a long deck (more than 10 slides). `title`, optional `number`, `subtitle`.
- `bullets`: a few points. `title`, `bullets` (3 to 6 short lines, one idea each, no full stops).
- `numbers`: headline indicators. `title`, `kpis` (1 to 4 of `{ label, value, format, delta?, deltaLabel?, higherIsBetter? }`). `delta` is a fraction (0.08 is +8%); set `higherIsBetter: false` when a drop is good news (costs, stock-outs). Large values are shortened ("R$ 48,2 mi").
- `chart`: one chart. `chart`: `bar` (compare categories or periods), `line` (a trend over many periods), `area` (a trend of a total), `pie` or `donut` (parts of a whole, at most 5 slices; the first series only). `x` is the category column, `series` the value columns with their labels, `format` how values read.
- `table`: rows to read one by one. `columns` (`{ key, label, format?, align? }`) and `data`. Up to 12 rows show per slide; more continue on the next slides on their own, so prefer a ranking (top 10) over a full list.
- `two-columns`: two blocks side by side (`left`, `right`, each `{ heading?, text?, bullets?, value? }`).
- `comparison`: before and after, or A against B (`before`, `after`, each with a `heading`). The right side is highlighted.
- `image`: a photo or diagram with text. `image` is a file in `public/` (copy uploads with `copy_upload_to_app`), `alt` describes it, `imageSide` puts it `left` or `right`.
- `quote`: one key message or a quote, with `author` and `role`.
- `closing`: the last slide (thanks, questions, contact).
- `custom`: last resort, for what no layout covers. `component` is a React component of your own in `src/slides/`. It is exported as an image, so the person cannot edit it in PowerPoint: say so when you use it.

## Writing slides
- One idea per slide. The title says the conclusion ("Ruptura caiu 12% em novembro"), not the topic ("Ruptura").
- Text in pt-BR, short. Numbers come from the data, never typed into a title by hand when a loader provides them.
- `notes` hold what the presenter says; they show only in the presenter window. Write them when the person gives talking points or the slide needs context.
- The deck is light. Use `theme: "escuro"` only when the person asks for a dark deck, and record it in DESIGN.md.
- Data on the slides is read when the deck opens; the footer shows that date. Do not write "atualizado em" yourself.
