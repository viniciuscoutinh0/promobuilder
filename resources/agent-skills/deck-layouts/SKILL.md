---
name: deck-layouts
description: Load before writing or changing slides in src/deck.ts. Explains the slide layouts, when to use each one, their fields and limits, and the speaker notes.
types: [deck]
---

# Slides and layouts

A presentation is data: `src/deck.ts` lists the slides, and the platform's layouts draw them in 16:9 with the Promofarma presentation design (the seal at the top, the red shapes in the corner, the footer with the data date and slide number), the presenter, the overview and the presenter window. You write only `src/deck.ts`, the data loaders in `src/data/` and their tests. Never edit `src/deck/*`, `src/App.tsx`, `src/main.tsx`, `src/lib/theme.ts`, `src/index.css` or `src/design-tokens.css`, and never create pages or routes: they are the platform's.

## The file
```ts
import { defineDeck } from "@/deck/types";
import { vendasPorSemana } from "@/data/vendas";

export default defineDeck({
  title: "Resultado de novembro",
  footer: "Promofarma · Resultado de novembro · Dezembro de 2026",
  slides: [
    { layout: "cover", eyebrow: "Comercial · Dezembro de 2026", title: "Resultado de novembro", subtitle: "Vendas das lojas contra a meta" },
    { layout: "chart", title: "Vendas passaram a meta na semana 2", chart: "bar", x: "semana", series: [{ key: "vendas", label: "Vendas" }], format: "currency", data: vendasPorSemana, notes: "Destacar a semana 2." },
    { layout: "closing", title: "Obrigado" },
  ],
});
```
The types in `src/deck/types.ts` list every field; the type check fails on an unknown layout or a missing field. The build also fails a deck with more than 40 slides or an empty required text.

## Which layout
- `cover`: the first slide. `title`, optional `subtitle`, `author`, `date`.
- `section`: opens a part of a long deck (more than 10 slides), or each presenter's part. `title`, optional `number` (drawn large, "01"), `subtitle`, `tag` (a red label, e.g. "Apresentação: Lucas").
- `bullets`: a few points. `title`, `bullets` (3 to 6 short lines, one idea each, no full stops).
- `numbers`: headline indicators. `title`, `kpis` (1 to 4 of `{ label, value, format, delta?, deltaLabel?, higherIsBetter?, note? }`). `note` is a short line under the number ("Meta R$ 59,0 mi · 98,6%"); a value whose change is bad news shows in red. `delta` is a fraction (0.08 is +8%); set `higherIsBetter: false` when a drop is good news (costs, stock-outs). Large values are shortened ("R$ 48,2 mi").
- `chart`: one chart. `chart`: `bar` (compare categories or periods), `line` (a trend over many periods), `area` (a trend of a total), `pie` or `donut` (parts of a whole, at most 5 slices; the first series only). `x` is the category column, `series` the value columns with their labels, `format` how values read.
- `table`: rows to read one by one. `columns` (`{ key, label, format?, align? }`) and `data`. Up to 10 rows show per slide; more continue on the next slides on their own, so prefer a ranking (top 10) over a full list.
- `two-columns`: two blocks side by side (`left`, `right`, each `{ heading?, text?, bullets?, value? }`).
- `comparison`: before and after, or A against B (`before`, `after`, each with a `heading`). The right side is highlighted.
- `cards`: 2 to 4 cards numbered 01, 02… side by side, each `{ title, text?, meta? }`: an agenda (`meta` holds the duration, "20 min"), the steps of a plan, the questions to answer. Optional `text` (an intro line) and `current` (the number of the card to highlight, from 1).
- `steps`: 2 to 4 steps of numbers that lead to a result, left to right with "›" between, each `{ value, label, text? }`; the last one is highlighted. Values are written as they show ("37,2%", "≈ +5%").
- `stats`: one large number (`main: { value, label }`) beside 1 to 4 smaller numbers (`items`, the same shape). For a date or milestone and the figures around it.
- `tags`: 1 to 3 groups side by side, each `{ value?, heading, text?, label?, tags }`, with up to 24 tags of codes: the stores, SKUs or channels a change covers ("7 lojas… Lojas: 18, 29, 69").
- `image`: a photo or diagram with text. `image` is a file in `public/` (copy uploads with `copy_upload_to_app`), `alt` describes it, `imageSide` puts it `left` or `right`.
- `quote`: one key message or a quote, with `author` and `role`.
- `closing`: the last slide (thanks, questions, contact).
- `custom`: last resort, for what no layout covers. `component` is a React component of your own in `src/slides/`. It is exported as an image, so the person cannot edit it in PowerPoint: say so when you use it.

## Backgrounds, eyebrows and highlights
- Every slide has a background, `tone`: `claro` (light gray), `escuro` (black) or `vermelho` (Promofarma red). By default the cover and closing are `vermelho`, a section is `escuro` and the other slides follow the deck's `theme` (`claro`). Alternate content slides between `claro` and `escuro` to give the deck rhythm and set apart comparisons and key figures (the Promofarma decks switch every slide or two), and use `vermelho` for a slide that calls the room to action.
- `eyebrow`: a short line in capitals above the title (the event and date on the cover, "Projeto desenvolvido com IA" on a section, the context of a slide). Any layout takes it.
- `highlight`: the slide's message in a red band under the content ("Meta EBITDA para 2027: 4%"). Content layouts take it (`bullets`, `numbers`, `chart`, `table`, `two-columns`, `comparison`, `cards`, `steps`, `stats`, `tags`, `image`). One short sentence, at most on every other slide.
- `footer` on the deck: the line at the bottom of every slide, e.g. "Promofarma · Loja Inteligente · Dezembro de 2026". Without it the footer reads "Promofarma · " and the title. The data date and slide number follow it on their own.
- In a bar chart, the first series is red and the second gray: put the series to stress first.

## Writing slides
- One idea per slide. The title says the conclusion ("Ruptura caiu 12% em novembro"), not the topic ("Ruptura").
- Text in pt-BR, short. Numbers come from the data, never typed into a title by hand when a loader provides them.
- `notes` hold what the presenter says; they show only in the presenter window. Write them when the person gives talking points or the slide needs context.
- The content slides are light. Use `theme: "escuro"` only when the person asks for a dark deck, and record it in DESIGN.md.
- Data on the slides is read when the deck opens; the footer shows that date. Do not write "atualizado em" yourself.
