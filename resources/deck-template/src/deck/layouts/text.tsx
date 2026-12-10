import { ArrowRight } from "lucide-react"
import { field } from "@/deck/fields"
import { SlideTitle, Wordmark } from "@/deck/frame"
import type { ResolvedSlide, Side } from "@/deck/types"
import { cn } from "@/lib/utils"

type Resolved<L extends ResolvedSlide["layout"]> = Extract<ResolvedSlide, { layout: L }>
type Placed = Pick<ResolvedSlide, "source">

export function Cover({ slide }: { slide: Resolved<"cover"> }) {
  return (
    <div className="flex flex-1 flex-col justify-center gap-8">
      <Wordmark className="h-10 w-auto self-start" />
      <div className="h-1.5 w-24 rounded-full bg-primary" />
      <h1 {...field(slide, "title")} className="max-w-4xl font-heading text-7xl leading-[1.05] font-semibold tracking-tight text-balance">{slide.title}</h1>
      {slide.subtitle && <p {...field(slide, "subtitle")} className="max-w-3xl text-3xl text-pretty text-muted-foreground">{slide.subtitle}</p>}
      {(slide.author || slide.date) && (
        <p className="text-xl text-muted-foreground">
          {slide.author && <span {...field(slide, "author")}>{slide.author}</span>}
          {slide.author && slide.date && " · "}
          {slide.date && <span {...field(slide, "date")}>{slide.date}</span>}
        </p>
      )}
    </div>
  )
}

export function Section({ slide }: { slide: Resolved<"section"> }) {
  return (
    <div className="flex flex-1 flex-col justify-center gap-6">
      {slide.number !== undefined && <span className="font-heading text-8xl font-semibold text-primary tabular-nums">{String(slide.number).padStart(2, "0")}</span>}
      <SlideTitle {...field(slide, "title")} className="text-6xl">{slide.title}</SlideTitle>
      {slide.subtitle && <p {...field(slide, "subtitle")} className="max-w-3xl text-2xl text-muted-foreground">{slide.subtitle}</p>}
    </div>
  )
}

function BulletList({ items, className, slide, path }: { items: string[]; className?: string; slide: Placed; path: string }) {
  return (
    <ul className={cn("flex flex-col gap-5", className)}>
      {items.map((item, index) => (
        <li key={index} className="flex gap-4">
          <span className="mt-[0.55em] size-2.5 shrink-0 rounded-full bg-primary" aria-hidden="true" />
          <span {...field(slide, `${path}.${index}`)} className="text-pretty">{item}</span>
        </li>
      ))}
    </ul>
  )
}

export function Bullets({ slide }: { slide: Resolved<"bullets"> }) {
  return (
    <div className="flex flex-1 flex-col gap-12">
      <SlideTitle {...field(slide, "title")}>{slide.title}</SlideTitle>
      <BulletList items={slide.bullets} slide={slide} path="bullets" className="max-w-5xl text-3xl leading-snug" />
    </div>
  )
}

function SideBlock({ side, className, slide, path }: { side: Side; className?: string; slide: Placed; path: string }) {
  return (
    <div className={cn("flex flex-col gap-5", className)}>
      {side.heading && <h3 {...field(slide, `${path}.heading`)} className="font-heading text-3xl font-semibold">{side.heading}</h3>}
      {side.value && <p {...field(slide, `${path}.value`)} className="font-heading text-6xl font-semibold tracking-tight tabular-nums">{side.value}</p>}
      {side.text && <p {...field(slide, `${path}.text`)} className="text-2xl leading-snug text-pretty text-muted-foreground">{side.text}</p>}
      {side.bullets && <BulletList items={side.bullets} slide={slide} path={`${path}.bullets`} className="text-2xl leading-snug" />}
    </div>
  )
}

export function TwoColumns({ slide }: { slide: Resolved<"two-columns"> }) {
  return (
    <div className="flex flex-1 flex-col gap-12">
      <SlideTitle {...field(slide, "title")}>{slide.title}</SlideTitle>
      <div className="grid flex-1 grid-cols-2 gap-16">
        <SideBlock side={slide.left} slide={slide} path="left" />
        <SideBlock side={slide.right} slide={slide} path="right" />
      </div>
    </div>
  )
}

export function Comparison({ slide }: { slide: Resolved<"comparison"> }) {
  return (
    <div className="flex flex-1 flex-col gap-12">
      <SlideTitle {...field(slide, "title")}>{slide.title}</SlideTitle>
      <div className="grid flex-1 grid-cols-[1fr_auto_1fr] items-start gap-10">
        <SideBlock side={slide.before} slide={slide} path="before" className="rounded-lg bg-muted p-10" />
        <ArrowRight className="mt-20 size-12 text-muted-foreground" aria-hidden="true" />
        <SideBlock side={slide.after} slide={slide} path="after" className="rounded-lg bg-pf-brand-tint p-10 ring-1 ring-pf-brand-line" />
      </div>
    </div>
  )
}

export function Image({ slide }: { slide: Resolved<"image"> }) {
  const imageFirst = slide.imageSide !== "right"
  return (
    <div className={cn("-mt-14 -ms-16 flex flex-1 gap-14", !imageFirst && "-ms-0 -me-16 flex-row-reverse")}>
      <img src={slide.image} alt={slide.alt} className="h-full w-[46%] shrink-0 object-cover" />
      <div className="flex flex-1 flex-col justify-center gap-8 pt-14">
        <SlideTitle {...field(slide, "title")} className="text-4xl">{slide.title}</SlideTitle>
        {slide.text && <p {...field(slide, "text")} className="text-2xl leading-snug text-pretty text-muted-foreground">{slide.text}</p>}
        {slide.bullets && <BulletList items={slide.bullets} slide={slide} path="bullets" className="text-2xl leading-snug" />}
      </div>
    </div>
  )
}

export function Quote({ slide }: { slide: Resolved<"quote"> }) {
  return (
    <figure className="flex flex-1 flex-col justify-center gap-10">
      <blockquote className="max-w-5xl font-heading text-5xl leading-tight font-medium tracking-tight text-balance">
        <span className="text-primary" aria-hidden="true">“</span>
        <span {...field(slide, "quote")}>{slide.quote}</span>
        <span className="text-primary" aria-hidden="true">”</span>
      </blockquote>
      {slide.author && (
        <figcaption className="text-2xl">
          <span {...field(slide, "author")} className="font-semibold">{slide.author}</span>
          {slide.role && (
            <span className="text-muted-foreground">
              {" · "}
              <span {...field(slide, "role")}>{slide.role}</span>
            </span>
          )}
        </figcaption>
      )}
    </figure>
  )
}

export function Closing({ slide }: { slide: Resolved<"closing"> }) {
  return (
    <div className="flex flex-1 flex-col items-center justify-center gap-8 text-center">
      <SlideTitle {...field(slide, "title")} className="text-7xl">{slide.title}</SlideTitle>
      {slide.subtitle && <p {...field(slide, "subtitle")} className="max-w-3xl text-3xl text-pretty text-muted-foreground">{slide.subtitle}</p>}
      {slide.contact && <p {...field(slide, "contact")} className="text-2xl">{slide.contact}</p>}
    </div>
  )
}
