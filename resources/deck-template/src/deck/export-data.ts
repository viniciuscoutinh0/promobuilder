// What the exporter reads from the page (ADR 0016): the deck with its data loaded, as plain data.
// Managed by the platform: do not edit.
import { formatCell, formatDelta, formatNumber } from "@/deck/format"
import type { Deck, Kpi, ResolvedSlide } from "@/deck/types"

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
  | { layout: "custom"; title?: string; notes?: string }
  | (Omit<NumbersSlide, "kpis"> & { kpis: ExportKpi[] })
  | (TableSlide & { cells: string[][] })

function exportSlide(slide: ResolvedSlide): ExportSlide {
  switch (slide.layout) {
    case "custom":
      return { layout: "custom", title: slide.title, notes: slide.notes }
    case "numbers":
      return {
        ...slide,
        kpis: slide.kpis.map((kpi) => ({
          ...kpi,
          text: formatNumber(kpi.value, kpi.format, { compact: true }),
          ...(kpi.delta === undefined ? {} : { deltaText: formatDelta(kpi.delta) }),
          good: kpi.delta === undefined || kpi.delta === 0 ? null : kpi.delta > 0 === (kpi.higherIsBetter ?? true),
        })),
      }
    case "table":
      return { ...slide, cells: slide.data.map((row) => slide.columns.map((column) => formatCell(row[column.key], column.format))) }
    default:
      return slide
  }
}

export type DeckExport = {
  title: string
  theme: "claro" | "escuro"
  /** When the data was read, as the footer shows it. */
  dataDate: string
  slides: ExportSlide[]
}

declare global {
  interface Window {
    /** Set once every slide of the export view is drawn. */
    __PB_DECK_EXPORT__?: DeckExport
  }
}

/** The page is the exporter's when its address has ?exportar. */
export const isExportPage = () => new URLSearchParams(window.location.search).has("exportar")

export function deckExport(deck: Deck, slides: ResolvedSlide[], dataDate: string): DeckExport {
  return {
    title: deck.title,
    theme: deck.theme ?? "claro",
    dataDate,
    slides: slides.map(exportSlide),
  }
}

/** The file name of a download, from the answer's Content-Disposition, or the fallback. */
export function downloadName(disposition: string | null, fallback: string): string {
  const encoded = disposition?.match(/filename\*=UTF-8''([^;]+)/i)?.[1]
  if (encoded) {
    try {
      return decodeURIComponent(encoded)
    } catch {
      return fallback
    }
  }
  return disposition?.match(/filename="([^"]+)"/i)?.[1] ?? fallback
}
