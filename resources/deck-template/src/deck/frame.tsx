import { useLayoutEffect, useRef, useState, type ComponentProps, type ReactNode } from "react"
import contract from "@/deck/contract.json"
import { cn } from "@/lib/utils"

/** Every slide is drawn at this size (16:9) and scaled to fit the screen, so text never reflows. */
export const SLIDE_WIDTH = contract.slide.width
export const SLIDE_HEIGHT = contract.slide.height

/** Scales its slide to the largest 16:9 box that fits the parent, centered. */
export function FitToParent({ children, className }: { children: ReactNode; className?: string }) {
  const ref = useRef<HTMLDivElement>(null)
  const [scale, setScale] = useState(0)

  useLayoutEffect(() => {
    const element = ref.current
    if (!element) return
    const measure = () => setScale(Math.min(element.clientWidth / SLIDE_WIDTH, element.clientHeight / SLIDE_HEIGHT))
    measure()
    const observer = new ResizeObserver(measure)
    observer.observe(element)
    return () => observer.disconnect()
  }, [])

  return (
    <div ref={ref} className={cn("relative flex size-full items-center justify-center overflow-hidden", className)}>
      {scale > 0 && <Scaled scale={scale}>{children}</Scaled>}
    </div>
  )
}

/** A slide at a fixed scale, for thumbnails. */
export function Scaled({ scale, children }: { scale: number; children: ReactNode }) {
  return (
    <div className="shrink-0 overflow-hidden" style={{ width: SLIDE_WIDTH * scale, height: SLIDE_HEIGHT * scale }}>
      <div className="origin-top-left" style={{ width: SLIDE_WIDTH, height: SLIDE_HEIGHT, transform: `scale(${scale})` }}>
        {children}
      </div>
    </div>
  )
}

// The exporter puts the logo the page shows into the .pptx.
const wordmark = { [contract.export.wordmarkAttribute]: "" }

/** The logo in the deck's theme: red on light, white on dark. */
export function Wordmark({ className }: { className?: string }) {
  return (
    <>
      <img src="/brand/wordmark.png" alt="Promofarma" {...wordmark} className={cn("dark:hidden", className)} />
      <img src="/brand/wordmark-branco.png" alt="Promofarma" {...wordmark} className={cn("hidden dark:block", className)} />
    </>
  )
}

/** The page of a slide: 16:9, the deck's background, and the footer with logo, data date and number. */
export function SlideFrame({
  number,
  count,
  dataDate,
  logo = true,
  className,
  children,
}: {
  number: number
  count: number
  dataDate: string
  /** False where the slide already shows the logo large (the cover). */
  logo?: boolean
  className?: string
  children: ReactNode
}) {
  return (
    <section
      aria-roledescription="slide"
      aria-label={`Slide ${number} de ${count}`}
      className={cn("relative flex flex-col bg-background font-sans text-foreground", className)}
      style={{ width: SLIDE_WIDTH, height: SLIDE_HEIGHT }}
    >
      <div className="flex min-h-0 flex-1 flex-col px-16 pt-14">{children}</div>
      <footer className="flex h-16 shrink-0 items-center gap-6 px-16 text-sm text-muted-foreground">
        {logo && <Wordmark className="h-5 w-auto" />}
        <span className="ms-auto">{dataDate}</span>
        <span className="tabular-nums">
          {number} / {count}
        </span>
      </footer>
    </section>
  )
}

export function SlideTitle({ className, ...props }: ComponentProps<"h2">) {
  return <h2 {...props} className={cn("font-heading text-5xl leading-tight font-semibold tracking-tight text-balance", className)}/>
}
