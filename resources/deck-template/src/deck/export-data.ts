// What the exporter reads from the page (ADR 0016): the deck with its data loaded, as plain data.
// Managed by the platform: do not edit.
import contract from "@/deck/contract.json"
import { columnAlign, footerLine, formatCell, formatDelta, formatNumber, kpiTone } from "@/deck/format"
import type { Column, Deck, Kpi, ResolvedSlide } from "@/deck/types"

type NumbersSlide = Extract<ResolvedSlide, { layout: "numbers" }>
type TableSlide = Extract<ResolvedSlide, { layout: "table" }>

/** An indicator with its numbers already written as the slide shows them. */
export type ExportKpi = Kpi & { text: string; deltaText?: string; good: boolean | null }

/**
 * A slide as the exporter gets it, with numbers written as on screen: a custom slide keeps no
 * component (it is exported as an image), indicators and table cells come as text.
 */
export type ExportSlide =
  | Exclude<ResolvedSlide, { layout: "custom" | "numbers" | "table" }>
  | { layout: "custom"; title?: string; notes?: string; tone: ResolvedSlide["tone"] }
  | (Omit<NumbersSlide, "kpis"> & { kpis: ExportKpi[] })
  | (Omit<TableSlide, "data" | "columns"> & { columns: (Column & { align: "left" | "right" })[]; cells: string[][] })

function exportSlide(slide: ResolvedSlide): ExportSlide {
  switch (slide.layout) {
    case "custom":
      return { layout: "custom", title: slide.title, notes: slide.notes, tone: slide.tone }
    case "numbers":
      return {
        ...slide,
        kpis: slide.kpis.map((kpi) => ({
          ...kpi,
          text: formatNumber(kpi.value, kpi.format, { compact: true }),
          ...(kpi.delta === undefined ? {} : { deltaText: formatDelta(kpi.delta) }),
          good: kpiTone(kpi),
        })),
      }
    case "table": {
      const { data, ...rest } = slide
      return {
        ...rest,
        columns: slide.columns.map((column) => ({ ...column, align: columnAlign(column) })),
        cells: data.map((row) => slide.columns.map((column) => formatCell(row[column.key], column.format))),
      }
    }
    default:
      return slide
  }
}

export type DeckExport = {
  title: string
  /** When the data was read. */
  dataDate: string
  /** The footer line of every slide, the data date included. */
  footer: string
  slides: ExportSlide[]
}

/** The page is the exporter's when its address has the contract's export query (?exportar). */
export const isExportPage = () => new URLSearchParams(window.location.search).has(contract.export.query)

export function deckExport(deck: Deck, slides: ResolvedSlide[], dataDate: string): DeckExport {
  return {
    title: deck.title,
    dataDate,
    footer: footerLine(deck, dataDate),
    slides: slides.map(exportSlide),
  }
}

/** Hands the deck to the exporter, which waits for it before reading or printing the page. */
export function publishExport(data: DeckExport): void {
  ;(window as unknown as Record<string, unknown>)[contract.export.global] = data
}
