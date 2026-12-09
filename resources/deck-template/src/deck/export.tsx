// The export view (?exportar): every slide in order at its design size, one per PDF page, for the
// exporter (ADR 0016). Managed by the platform: do not edit.
import { useEffect } from "react"
import { SLIDE_HEIGHT, SLIDE_WIDTH } from "@/deck/frame"
import { deckExport } from "@/deck/export-data"
import { SlideView } from "@/deck/slide"
import type { Deck, ResolvedSlide } from "@/deck/types"

export function ExportView({ deck, slides, dataDate }: { deck: Deck; slides: ResolvedSlide[]; dataDate: string }) {
  useEffect(() => {
    // After the first paint of every slide: the exporter waits for this before reading or printing.
    const frame = requestAnimationFrame(() => {
      window.__PB_DECK_EXPORT__ = deckExport(deck, slides, dataDate)
    })
    return () => cancelAnimationFrame(frame)
  }, [deck, slides, dataDate])

  return (
    <main className="bg-background">
      <style>{`@page { size: ${SLIDE_WIDTH}px ${SLIDE_HEIGHT}px; margin: 0 } html, body { margin: 0 }`}</style>
      {slides.map((slide, index) => (
        <div key={index} data-export-slide={index} className="overflow-hidden break-after-page last:break-after-auto" style={{ width: SLIDE_WIDTH, height: SLIDE_HEIGHT }}>
          <SlideView slide={slide} number={index + 1} count={slides.length} dataDate={dataDate} />
        </div>
      ))}
    </main>
  )
}
