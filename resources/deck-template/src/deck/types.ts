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

type SlideBase = {
  /** What the presenter says on this slide; shown only in the presenter window. */
  notes?: string
}

export type CoverSlide = SlideBase & { layout: "cover"; title: string; subtitle?: string; author?: string; date?: string }
export type SectionSlide = SlideBase & { layout: "section"; title: string; subtitle?: string; number?: number }
export type BulletsSlide = SlideBase & { layout: "bullets"; title: string; bullets: string[] }
export type NumbersSlide = SlideBase & { layout: "numbers"; title: string; kpis: DataSource<Kpi[]>; caption?: string }
export type ChartSlide = SlideBase & {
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
export type TableSlide = SlideBase & {
  layout: "table"
  title: string
  columns: Column[]
  data: DataSource<Rows>
  caption?: string
}
export type TwoColumnsSlide = SlideBase & { layout: "two-columns"; title: string; left: Side; right: Side }
export type ComparisonSlide = SlideBase & { layout: "comparison"; title: string; before: Side & { heading: string }; after: Side & { heading: string } }
export type ImageSlide = SlideBase & {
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
  | ImageSlide
  | QuoteSlide
  | ClosingSlide
  | CustomSlide

export const LAYOUTS = ["cover", "section", "bullets", "numbers", "chart", "table", "two-columns", "comparison", "image", "quote", "closing", "custom"] as const satisfies readonly Slide["layout"][]

export type Deck = {
  title: string
  /** One theme for the whole deck. Light unless DESIGN.md asks for dark. */
  theme?: Theme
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
}

/** Types the deck and keeps its literal layouts checked. */
export function defineDeck(deck: Deck): Deck {
  return deck
}
