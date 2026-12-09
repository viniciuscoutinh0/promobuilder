// What the exporter reads from the page (ADR 0016): the deck with its data loaded, as plain data.
// Managed by the platform: do not edit.
import type { Deck, ResolvedSlide } from "@/deck/types"

/** A slide as the exporter gets it: a custom slide keeps no component, it is exported as an image. */
export type ExportSlide = Exclude<ResolvedSlide, { layout: "custom" }> | { layout: "custom"; title?: string; notes?: string }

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
    slides: slides.map((slide): ExportSlide => (slide.layout === "custom" ? { layout: "custom", title: slide.title, notes: slide.notes } : slide)),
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
