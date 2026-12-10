import type { ComponentType } from "react"
import type { Theme } from "@/lib/theme"

// The deck is data (ADR 0015): src/deck.ts lists the slides, and the layouts in src/deck/layouts
// draw them. The same list feeds the presenter and the export.

/** A table row: column name to value. */
export type Rows = Record<string, string | number | null>[]

/** Fixed data, or a function that loads it (from the company's data or the project's tables). */
export type DataSource<T> = T | (() => Promise<T>)

/** How a number is written on a slide. */
export type NumberFormat = "number" | "currency" | "percent"

/** One indicator of a "numbers" slide. */
export type Kpi = {
  label: string
  value: number
  format?: NumberFormat
  /** Change against the previous period, as a fraction: 0.12 is +12%. */
  delta?: number
  /** What the change compares with, e.g. "vs. mês anterior". */
  deltaLabel?: string
  /** False when a drop is good news (costs, stock-outs). Defaults to true. */
  higherIsBetter?: boolean
  /** A short line under the number, e.g. "Meta R$ 59,0 mi · 98,6%". */
  note?: string
}

export const CHARTS = ["bar", "line", "area", "pie", "donut"] as const

export type ChartKind = (typeof CHARTS)[number]

export type Series = { key: string; label: string }

export type Column = {
  key: string
  label: string
  format?: NumberFormat
  align?: "left" | "right"
}

/** One side of a "two-columns" or "comparison" slide. */
export type Side = {
  heading?: string
  text?: string
  bullets?: string[]
  /** A headline number of the side, already written as it shows ("R$ 1,2 mi"). */
  value?: string
}

/** The background of a slide: light gray, black or Promofarma red. */
export const TONES = ["claro", "escuro", "vermelho"] as const

export type Tone = (typeof TONES)[number]

type SlideBase = {
  /** What the presenter says on this slide; shown only in the presenter window. */
  notes?: string
  /** The slide's background. Defaults to red on the cover and closing, black on a section, the deck's theme elsewhere. */
  tone?: Tone
  /** A short line in capitals above the title, e.g. "Loja inteligente · Dezembro de 2026". */
  eyebrow?: string
}

/** A slide with content under its title. */
export type ContentBase = SlideBase & {
  /** The slide's message in a red band under the content, e.g. "Meta EBITDA para 2027: 4%". */
  highlight?: string
}

/** A numbered card of a "cards" slide. */
export type Card = {
  title: string
  text?: string
  /** A short note in the card's corner, e.g. "20 min". */
  meta?: string
}

/** One number of a "steps" slide, written as it shows ("40%"). */
export type Step = { value: string; label: string; text?: string }

/** One number of a "stats" slide, written as it shows ("1.200"). */
export type Stat = { value: string; label: string }

/** A group of a "tags" slide: a count, what it means and the codes it covers. */
export type TagGroup = {
  /** The group's number, written as it shows ("7"). */
  value?: string
  heading: string
  text?: string
  /** What the tags are, e.g. "Lojas". */
  label?: string
  tags: string[]
}

export type CoverSlide = SlideBase & { layout: "cover"; title: string; subtitle?: string; author?: string; date?: string }
export type SectionSlide = SlideBase & {
  layout: "section"
  title: string
  subtitle?: string
  number?: number
  /** A red label under the title, e.g. "Apresentação: Lucas". */
  tag?: string
}
export type BulletsSlide = ContentBase & { layout: "bullets"; title: string; bullets: string[] }
export type NumbersSlide = ContentBase & { layout: "numbers"; title: string; kpis: DataSource<Kpi[]>; caption?: string }
export type ChartSlide = ContentBase & {
  layout: "chart"
  title: string
  chart: ChartKind
  data: DataSource<Rows>
  /** Column of the categories (x axis, or the slices of a pie). */
  x: string
  /** Columns drawn; a pie or donut draws only the first. */
  series: Series[]
  format?: NumberFormat
  caption?: string
}
export type TableSlide = ContentBase & {
  layout: "table"
  title: string
  columns: Column[]
  data: DataSource<Rows>
  caption?: string
}
export type TwoColumnsSlide = ContentBase & { layout: "two-columns"; title: string; left: Side; right: Side }
export type ComparisonSlide = ContentBase & { layout: "comparison"; title: string; before: Side & { heading: string }; after: Side & { heading: string } }
export type CardsSlide = ContentBase & {
  layout: "cards"
  title: string
  /** An intro line under the title. */
  text?: string
  items: Card[]
  /** The number of the card to highlight, from 1, e.g. the agenda item being presented. */
  current?: number
}
/** Numbers that lead to a result, left to right; the last one is highlighted. */
export type StepsSlide = ContentBase & { layout: "steps"; title: string; steps: Step[] }
/** One large number and a few smaller ones beside it. */
export type StatsSlide = ContentBase & { layout: "stats"; title: string; main: Stat; items: Stat[] }
export type TagsSlide = ContentBase & { layout: "tags"; title: string; groups: TagGroup[] }
export type ImageSlide = ContentBase & {
  layout: "image"
  title: string
  /** A file in public/, e.g. "/fotos/loja.jpg". */
  image: string
  alt: string
  text?: string
  bullets?: string[]
  imageSide?: "left" | "right"
}
export type QuoteSlide = SlideBase & { layout: "quote"; quote: string; author?: string; role?: string }
export type ClosingSlide = SlideBase & { layout: "closing"; title: string; subtitle?: string; contact?: string }
/** Free TSX, for what no layout covers. The export turns it into an image. */
export type CustomSlide = SlideBase & { layout: "custom"; title?: string; component: ComponentType }

export type Slide =
  | CoverSlide
  | SectionSlide
  | BulletsSlide
  | NumbersSlide
  | ChartSlide
  | TableSlide
  | TwoColumnsSlide
  | ComparisonSlide
  | CardsSlide
  | StepsSlide
  | StatsSlide
  | TagsSlide
  | ImageSlide
  | QuoteSlide
  | ClosingSlide
  | CustomSlide

export const LAYOUTS = ["cover", "section", "bullets", "numbers", "chart", "table", "two-columns", "comparison", "cards", "steps", "stats", "tags", "image", "quote", "closing", "custom"] as const satisfies readonly Slide["layout"][]

export type Deck = {
  title: string
  /** The default background of the content slides and the presenter's screens. Light unless DESIGN.md asks for dark. */
  theme?: Theme
  /** The footer line of every slide, e.g. "Promofarma · Loja Inteligente · Dezembro de 2026". Defaults to "Promofarma · " and the title. */
  footer?: string
  slides: Slide[]
}

/** A slide ready to draw: its data loaded and long tables split into pages. */
export type ResolvedSlide = (
  | Exclude<Slide, NumbersSlide | ChartSlide | TableSlide>
  | (Omit<NumbersSlide, "kpis"> & { kpis: Kpi[] })
  | (Omit<ChartSlide, "data"> & { data: Rows })
  | (Omit<TableSlide, "data"> & { data: Rows; page?: { index: number; count: number }; firstRow?: number })
  | { layout: "error"; title: string; message: string; notes?: string }
) & {
  /** Position of the slide in deck.slides, for Visual Edits (a long table fills several slides). */
  source: number
  /** The slide's background, its default already applied. */
  tone: Tone
}

/** The resolved slide of one layout. */
export type Resolved<L extends ResolvedSlide["layout"]> = Extract<ResolvedSlide, { layout: L }>

/** Types the deck and keeps its literal layouts checked. */
export function defineDeck(deck: Deck): Deck {
  return deck
}
