import { useLayoutEffect, useRef, useState } from "react"
import { Scaled, SLIDE_WIDTH } from "@/deck/frame"
import { SlideView } from "@/deck/slide"
import type { ResolvedSlide } from "@/deck/types"
import { cn } from "@/lib/utils"

/** Every slide as a thumbnail; picking one goes to it. */
export function Overview({
  slides,
  dataDate,
  current,
  onPick,
}: {
  slides: ResolvedSlide[]
  dataDate: string
  current: number
  onPick: (index: number) => void
}) {
  const grid = useRef<HTMLDivElement>(null)
  const [scale, setScale] = useState(0)

  useLayoutEffect(() => {
    const element = grid.current
    if (!element) return
    // Four thumbnails per row on wide screens, two on narrow ones, 16px apart.
    const measure = () => {
      const columns = element.clientWidth >= 1024 ? 4 : 2
      setScale((element.clientWidth - 16 * (columns - 1)) / columns / SLIDE_WIDTH)
    }
    measure()
    const observer = new ResizeObserver(measure)
    observer.observe(element)
    return () => observer.disconnect()
  }, [])

  useLayoutEffect(() => {
    const thumbnail = grid.current?.querySelector<HTMLElement>('[aria-current="true"]')
    thumbnail?.scrollIntoView({ block: "nearest" })
    thumbnail?.focus({ preventScroll: true })
  }, [scale, current])

  return (
    <div className="h-dvh overflow-y-auto bg-muted p-6">
      <h1 className="sr-only">Visão geral dos slides</h1>
      {/* Enter and Space pick the focused thumbnail; the arrows still move the current slide. */}
      <div ref={grid} className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        {scale > 0 &&
          slides.map((slide, index) => (
            <button
              key={index}
              type="button"
              aria-current={index === current}
              data-own-keys
              aria-label={`Ir para o slide ${index + 1}`}
              onClick={() => onPick(index)}
              className={cn(
                "overflow-hidden rounded-md text-left shadow-sm ring-1 ring-foreground/10 transition-shadow outline-none hover:ring-foreground/30 focus-visible:ring-3 focus-visible:ring-ring/50",
                index === current && "ring-2 ring-primary hover:ring-primary",
              )}
            >
              <div inert className="pointer-events-none">
                <Scaled scale={scale}>
                  <SlideView slide={slide} number={index + 1} count={slides.length} dataDate={dataDate} />
                </Scaled>
              </div>
            </button>
          ))}
      </div>
    </div>
  )
}
