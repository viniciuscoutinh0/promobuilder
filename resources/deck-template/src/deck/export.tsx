// The export view (?exportar): every slide in order at its design size, one per PDF page, for the
// exporter (ADR 0016). Managed by the platform: do not edit.
import { useEffect } from "react"
import contract from "@/deck/contract.json"
import { deckExport, publishExport } from "@/deck/export-data"
import { footerLine } from "@/deck/format"
import { SlideView } from "@/deck/slide"
import type { Deck, ResolvedSlide } from "@/deck/types"

const { width, height } = contract.slide

export function ExportView({ deck, slides, dataDate }: { deck: Deck; slides: ResolvedSlide[]; dataDate: string }) {
  useEffect(() => {
    // Once the fonts are in and the charts, which measure their box after the first paint, are drawn.
    let active = true
    document.fonts.ready.then(() =>
      requestAnimationFrame(() => requestAnimationFrame(() => active && publishExport(deckExport(deck, slides, dataDate)))),
    )
    return () => {
      active = false
    }
  }, [deck, slides, dataDate])

  const footer = footerLine(deck, dataDate)
  return (
    <main className="bg-background">
      <style>{`@page { size: ${width}px ${height}px; margin: 0 } html, body { margin: 0 }`}</style>
      {slides.map((slide, index) => (
        <div
          key={index}
          {...{ [contract.export.slideAttribute]: index }}
          className="overflow-hidden break-after-page last:break-after-auto"
          style={{ width, height }}
        >
          <SlideView slide={slide} number={index + 1} count={slides.length} footer={footer} />
        </div>
      ))}
    </main>
  )
}
