import { useLayoutEffect, useRef, useState, type ComponentProps, type ReactNode } from "react"
import contract from "@/deck/contract.json"
import type { Tone } from "@/deck/types"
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

/** The Promofarma seal at the top of every slide: white logo on red, or red logo on white over a red slide. */
export function LogoSeal({ tone }: { tone: Tone }) {
  return (
    <div className="absolute top-10 left-[84px] flex h-10 items-center rounded-lg bg-(--deck-logo) px-3.5">
      <img src={tone === "vermelho" ? contract.brand.wordmark : contract.brand.wordmarkWhite} alt="Promofarma" className="h-5 w-auto" />
    </div>
  )
}

/**
 * The shapes of the slide's bottom right corner, the design's motif: a quarter circle in the corner
 * and rounded squares beside it, larger on the cover and closing ("hero").
 */
function Shapes({ hero }: { hero: boolean }) {
  const { content, hero: big } = contract.slide.shapes
  const shapes = hero ? big : content
  return (
    <div aria-hidden="true" className="pointer-events-none absolute inset-0 overflow-hidden">
      <div className="absolute right-0 bottom-0 rounded-tl-full bg-(--deck-shape-2)" style={{ width: shapes.circle, height: shapes.circle }} />
      {shapes.squares.map((square, index) => (
        <div
          key={index}
          className={cn("absolute rounded-[25%]", index === 0 ? "bg-(--deck-shape-1)" : "bg-(--deck-shape-3)")}
          style={{ left: square.x, top: square.y, width: square.size, height: square.size }}
        />
      ))}
    </div>
  )
}

/** The page of a slide: 16:9, its background, the seal, the corner shapes and the footer line with the slide's number. */
export function SlideFrame({
  tone,
  hero = false,
  number,
  count,
  footer,
  className,
  children,
}: {
  tone: Tone
  /** The cover and closing: larger shapes. */
  hero?: boolean
  number: number
  count: number
  footer: string
  className?: string
  children: ReactNode
}) {
  return (
    <section
      aria-roledescription="slide"
      aria-label={`Slide ${number} de ${count}`}
      data-tone={tone}
      className={cn("relative isolate overflow-hidden bg-background font-sans text-foreground", className)}
      style={{ width: SLIDE_WIDTH, height: SLIDE_HEIGHT }}
    >
      <Shapes hero={hero} />
      <LogoSeal tone={tone} />
      <div className="absolute inset-x-[84px] top-[112px] bottom-[72px] flex flex-col">{children}</div>
      <footer className="absolute bottom-0 left-[84px] flex h-[72px] items-center gap-4 text-sm text-foreground/80">
        <span>{footer}</span>
        <span className="tabular-nums">
          {number} / {count}
        </span>
      </footer>
    </section>
  )
}

/** A short line in capitals above a title. */
export function Eyebrow({ className, ...props }: ComponentProps<"p">) {
  return <p {...props} className={cn("text-[13px] font-semibold tracking-[0.2em] text-(--deck-eyebrow) uppercase", className)} />
}

export function SlideTitle({ className, ...props }: ComponentProps<"h2">) {
  return <h2 {...props} className={cn("font-heading text-[42px] leading-tight font-bold tracking-tight text-balance", className)} />
}

/** The slide's message in a band under the content. */
export function Highlight({ className, ...props }: ComponentProps<"p">) {
  return <p {...props} className={cn("max-w-[72%] self-start rounded-lg bg-(--deck-band) px-5 py-3 text-lg font-semibold text-(--deck-band-foreground)", className)} />
}
