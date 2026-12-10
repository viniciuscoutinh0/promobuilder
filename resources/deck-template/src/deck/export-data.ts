// What the exporter reads from the page (ADR 0016): the deck with its data loaded, as plain data.
// Managed by the platform: do not edit.
import contract from "@/deck/contract.json"
import { columnAlign, footerLine, formatCell, formatDelta, formatNumber, kpiTone } from "@/deck/format"
import { isHero, kpiLayout, pageTitle, statsPerRow, sealWordmark, ordinal, showsValueLabels, stepRole, tableRows, type StepRole } from "@/deck/look"
import type { Card, Column, Deck, Kpi, ResolvedSlide, Step } from "@/deck/types"

type Of<L extends ResolvedSlide["layout"]> = Extract<ResolvedSlide, { layout: L }>

/** An indicator with its numbers already written as the slide shows them. */
export type ExportKpi = Kpi & { text: string; deltaText?: string; good: boolean | null }

/**
 * A slide as the exporter gets it: numbers written as on screen and the look the page decided
 * (look.ts), so the exporter only draws. A custom slide keeps no component (it is exported as an image).
 */
export type ExportSlide = { hero: boolean; wordmark: "red" | "white" } & (
  | Exclude<ResolvedSlide, { layout: "custom" | "numbers" | "table" | "chart" | "section" | "cards" | "steps" | "stats" }>
  | { layout: "custom"; title?: string; notes?: string; tone: ResolvedSlide["tone"] }
  | (Omit<Of<"numbers">, "kpis"> & { kpis: ExportKpi[]; perRow: number; valueSize: number })
  | (Omit<Of<"table">, "data" | "columns"> & { columns: (Column & { align: "left" | "right" })[]; cells: string[][]; rowHeight: number; compact: boolean; pageTitle: string })
  | (Of<"chart"> & { valueLabels: boolean })
  | (Of<"section"> & { numberText?: string })
  | (Of<"stats"> & { perRow: number })
  | (Omit<Of<"cards">, "items"> & { items: (Card & { number: string; current: boolean })[] })
  | (Omit<Of<"steps">, "steps"> & { steps: (Step & { role: StepRole })[] })
)

function exportSlide(slide: ResolvedSlide): ExportSlide {
  return { ...exportContent(slide), hero: isHero(slide.layout), wordmark: sealWordmark(slide.tone) }
}

type ExportContent = ExportSlide extends infer S ? (S extends unknown ? Omit<S, "hero" | "wordmark"> : never) : never

function exportContent(slide: ResolvedSlide): ExportContent {
  switch (slide.layout) {
    case "custom":
      return { layout: "custom", title: slide.title, notes: slide.notes, tone: slide.tone }
    case "numbers":
      return {
        ...slide,
        ...kpiLayout(slide.kpis.length),
        kpis: slide.kpis.map((kpi) => ({
          ...kpi,
          text: formatNumber(kpi.value, kpi.format, { compact: true }),
          ...(kpi.delta === undefined ? {} : { deltaText: formatDelta(kpi.delta) }),
          good: kpiTone(kpi),
        })),
      }
    case "table": {
      const { data, ...rest } = slide
      const rows = tableRows(data.length)
      return {
        ...rest,
        pageTitle: pageTitle(slide),
        rowHeight: rows.height,
        compact: rows.compact,
        columns: slide.columns.map((column) => ({ ...column, align: columnAlign(column) })),
        cells: data.map((row) => slide.columns.map((column) => formatCell(row[column.key], column.format))),
      }
    }
    case "chart":
      return { ...slide, valueLabels: showsValueLabels(slide) }
    case "section":
      return { ...slide, ...(slide.number === undefined ? {} : { numberText: ordinal(slide.number) }) }
    case "stats":
      return { ...slide, perRow: statsPerRow(slide.items.length) }
    case "cards":
      return { ...slide, items: slide.items.map((item, index) => ({ ...item, number: ordinal(index + 1), current: slide.current === index + 1 })) }
    case "steps":
      return { ...slide, steps: slide.steps.map((step, index) => ({ ...step, role: stepRole(index, slide.steps.length) })) }
    default:
      return { ...slide }
  }
}

export type DeckExport = {
  title: string
  /** The footer line of every slide, the data date included. */
  footer: string
  slides: ExportSlide[]
}

/** The page is the exporter's when its address has the contract's export query (?exportar). */
export const isExportPage = () => new URLSearchParams(window.location.search).has(contract.export.query)

export function deckExport(deck: Deck, slides: ResolvedSlide[], dataDate: string): DeckExport {
  return {
    title: deck.title,
    footer: footerLine(deck, dataDate),
    slides: slides.map(exportSlide),
  }
}

/** Hands the deck to the exporter, which waits for it before reading or printing the page. */
export function publishExport(data: DeckExport): void {
  ;(window as unknown as Record<string, unknown>)[contract.export.global] = data
}
