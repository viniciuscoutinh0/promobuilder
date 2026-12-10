import { ChevronRight } from "lucide-react"
import type { ReactNode } from "react"
import { field } from "@/deck/fields"
import { Eyebrow, Highlight, SlideTitle } from "@/deck/frame"
import type { Resolved, ResolvedSlide, Side } from "@/deck/types"
import { cn } from "@/lib/utils"

type Placed = Pick<ResolvedSlide, "source">

/** The eyebrow and the title at the top of a content slide. */
export function Heading({ slide, title, children }: { slide: Placed & { eyebrow?: string }; title: string; children?: ReactNode }) {
  return (
    <div className="flex flex-col gap-2">
      {slide.eyebrow && <Eyebrow {...field(slide, "eyebrow")}>{slide.eyebrow}</Eyebrow>}
      <SlideTitle {...field(slide, "title")}>
        {title}
        {children}
      </SlideTitle>
    </div>
  )
}

/** A content slide: heading, the layout's content, and the highlight band when the slide has one. */
export function ContentSlide({ slide, title, children, className }: { slide: Placed & { eyebrow?: string; highlight?: string }; title: string; children: ReactNode; className?: string }) {
  return (
    <div className={cn("flex flex-1 flex-col gap-7", className)}>
      <Heading slide={slide} title={title} />
      {children}
      {slide.highlight && <Highlight {...field(slide, "highlight")}>{slide.highlight}</Highlight>}
    </div>
  )
}

export function Cover({ slide }: { slide: Resolved<"cover"> }) {
  return (
    <div className="flex flex-1 flex-col justify-center gap-6 pb-10">
      {slide.eyebrow && <Eyebrow {...field(slide, "eyebrow")}>{slide.eyebrow}</Eyebrow>}
      <h1 {...field(slide, "title")} className="max-w-[760px] font-heading text-[64px] leading-[1.08] font-bold tracking-tight text-balance">{slide.title}</h1>
      {slide.subtitle && <p {...field(slide, "subtitle")} className="max-w-[680px] text-2xl text-pretty text-foreground/85">{slide.subtitle}</p>}
      {(slide.author || slide.date) && (
        <p className="text-lg text-foreground/85">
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
    <div className="flex flex-1 flex-col justify-center gap-4 pb-6">
      {slide.eyebrow && <Eyebrow {...field(slide, "eyebrow")} className="mb-4">{slide.eyebrow}</Eyebrow>}
      {slide.number !== undefined && (
        <span className="font-heading text-[96px] leading-none font-bold text-primary tabular-nums">{String(slide.number).padStart(2, "0")}</span>
      )}
      <SlideTitle {...field(slide, "title")} className="text-[52px]">{slide.title}</SlideTitle>
      {slide.subtitle && <p {...field(slide, "subtitle")} className="max-w-3xl text-xl text-foreground/85">{slide.subtitle}</p>}
      {slide.tag && (
        <Highlight {...field(slide, "tag")} className="mt-4">
          {slide.tag}
        </Highlight>
      )}
    </div>
  )
}

function BulletList({ items, className, slide, path }: { items: string[]; className?: string; slide: Placed; path: string }) {
  return (
    <ul className={cn("flex flex-col gap-4", className)}>
      {items.map((item, index) => (
        <li key={index} className="flex gap-4">
          <span className="mt-[0.5em] size-2.5 shrink-0 rounded-[3px] bg-primary [[data-current]_&]:bg-current" aria-hidden="true" />
          <span {...field(slide, `${path}.${index}`)} className="text-pretty">{item}</span>
        </li>
      ))}
    </ul>
  )
}

export function Bullets({ slide }: { slide: Resolved<"bullets"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <BulletList items={slide.bullets} slide={slide} path="bullets" className="max-w-[920px] text-[26px] leading-snug" />
    </ContentSlide>
  )
}

function SideBlock({ side, current = false, slide, path }: { side: Side; current?: boolean; slide: Placed; path: string }) {
  return (
    <div
      data-current={current || undefined}
      className={cn("flex flex-col gap-4 rounded-xl p-8", current ? "bg-(--deck-current) text-(--deck-current-foreground) [&_p]:text-current" : "bg-card text-card-foreground")}
    >
      {side.heading && <h3 {...field(slide, `${path}.heading`)} className="font-heading text-2xl font-bold">{side.heading}</h3>}
      {side.value && <p {...field(slide, `${path}.value`)} className="font-heading text-5xl font-bold tracking-tight tabular-nums">{side.value}</p>}
      {side.text && <p {...field(slide, `${path}.text`)} className="text-xl leading-snug text-pretty text-muted-foreground">{side.text}</p>}
      {side.bullets && <BulletList items={side.bullets} slide={slide} path={`${path}.bullets`} className="text-xl leading-snug" />}
    </div>
  )
}

export function TwoColumns({ slide }: { slide: Resolved<"two-columns"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className="grid grid-cols-2 items-start gap-6">
        <SideBlock side={slide.left} slide={slide} path="left" />
        <SideBlock side={slide.right} slide={slide} path="right" />
      </div>
    </ContentSlide>
  )
}

export function Comparison({ slide }: { slide: Resolved<"comparison"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-4">
        <SideBlock side={slide.before} slide={slide} path="before" />
        <ChevronRight className="size-8 text-muted-foreground" aria-hidden="true" />
        <SideBlock side={slide.after} slide={slide} path="after" current />
      </div>
    </ContentSlide>
  )
}

export function Image({ slide }: { slide: Resolved<"image"> }) {
  const imageFirst = slide.imageSide !== "right"
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className={cn("flex min-h-0 flex-1 gap-10 pb-6", !imageFirst && "flex-row-reverse")}>
        <img src={slide.image} alt={slide.alt} className="h-full w-[48%] shrink-0 rounded-xl object-cover" />
        <div className="flex flex-1 flex-col justify-center gap-6">
          {slide.text && <p {...field(slide, "text")} className="text-2xl leading-snug text-pretty text-muted-foreground">{slide.text}</p>}
          {slide.bullets && <BulletList items={slide.bullets} slide={slide} path="bullets" className="text-2xl leading-snug" />}
        </div>
      </div>
    </ContentSlide>
  )
}

export function Quote({ slide }: { slide: Resolved<"quote"> }) {
  return (
    <figure className="flex flex-1 flex-col justify-center gap-8 pb-10">
      {slide.eyebrow && <Eyebrow {...field(slide, "eyebrow")}>{slide.eyebrow}</Eyebrow>}
      <blockquote className="max-w-[920px] font-heading text-[44px] leading-tight font-bold tracking-tight text-balance">
        <span className="text-primary" aria-hidden="true">“</span>
        <span {...field(slide, "quote")}>{slide.quote}</span>
        <span className="text-primary" aria-hidden="true">”</span>
      </blockquote>
      {slide.author && (
        <figcaption className="text-xl">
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
    <div className="flex flex-1 flex-col justify-center gap-6 pb-10">
      {slide.eyebrow && <Eyebrow {...field(slide, "eyebrow")}>{slide.eyebrow}</Eyebrow>}
      <h2 {...field(slide, "title")} className="max-w-[760px] font-heading text-[64px] leading-[1.08] font-bold tracking-tight text-balance">{slide.title}</h2>
      {slide.subtitle && <p {...field(slide, "subtitle")} className="max-w-[680px] text-2xl text-pretty text-foreground/85">{slide.subtitle}</p>}
      {slide.contact && <p {...field(slide, "contact")} className="text-xl font-semibold">{slide.contact}</p>}
    </div>
  )
}
