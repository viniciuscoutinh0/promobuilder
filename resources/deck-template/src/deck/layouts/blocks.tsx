import { ChevronRight } from "lucide-react"
import { Fragment } from "react"
import { field } from "@/deck/fields"
import { ContentSlide } from "@/deck/layouts/text"
import type { Resolved } from "@/deck/types"
import { cn } from "@/lib/utils"


/** A card's number as the slide writes it: 01, 02… */
const ordinal = (index: number) => String(index + 1).padStart(2, "0")

export function Cards({ slide }: { slide: Resolved<"cards"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      {slide.text && <p {...field(slide, "text")} className="-mt-3 max-w-[920px] text-xl leading-snug text-pretty text-foreground/85">{slide.text}</p>}
      <div className="grid gap-4" style={{ gridTemplateColumns: `repeat(${slide.items.length}, minmax(0, 1fr))` }}>
        {slide.items.map((card, index) => {
          const current = slide.current === index + 1
          return (
            <div key={index} className={cn("flex min-w-0 flex-col gap-3 rounded-xl p-6", current ? "bg-(--deck-current) text-(--deck-current-foreground)" : "bg-card text-card-foreground")}>
              <div className="flex items-baseline justify-between gap-3">
                <span className={cn("font-heading text-[32px] leading-none font-bold tabular-nums", !current && "text-primary")}>{ordinal(index)}</span>
                {card.meta && <span {...field(slide, `items.${index}.meta`)} className={cn("text-base font-semibold", !current && "text-muted-foreground")}>{card.meta}</span>}
              </div>
              <h3 {...field(slide, `items.${index}.title`)} className="font-heading text-[22px] leading-tight font-bold text-balance">{card.title}</h3>
              {card.text && <p {...field(slide, `items.${index}.text`)} className={cn("text-base leading-snug text-pretty", !current && "text-muted-foreground")}>{card.text}</p>}
            </div>
          )
        })}
      </div>
    </ContentSlide>
  )
}

export function Steps({ slide }: { slide: Resolved<"steps"> }) {
  const last = slide.steps.length - 1
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className="flex items-stretch gap-2">
        {slide.steps.map((step, index) => (
          <Fragment key={index}>
            {index > 0 && <ChevronRight className="size-6 shrink-0 self-center text-muted-foreground" aria-hidden="true" />}
            <div className={cn("flex min-w-0 flex-1 flex-col gap-2 rounded-xl p-6", index === last ? "bg-(--deck-current) text-(--deck-current-foreground)" : "bg-card text-card-foreground")}>
              <p {...field(slide, `steps.${index}.value`)} className={cn("font-heading text-[44px] leading-tight font-bold tracking-tight whitespace-nowrap tabular-nums", index > 0 && index < last && "text-primary")}>
                {step.value}
              </p>
              <p {...field(slide, `steps.${index}.label`)} className="text-lg font-bold">{step.label}</p>
              {step.text && <p {...field(slide, `steps.${index}.text`)} className={cn("text-base leading-snug", index !== last && "text-muted-foreground")}>{step.text}</p>}
            </div>
          </Fragment>
        ))}
      </div>
    </ContentSlide>
  )
}

export function Stats({ slide }: { slide: Resolved<"stats"> }) {
  const columns = slide.items.length > 2 ? 2 : 1
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className="grid grid-cols-[3fr_5fr] gap-4">
        <div className="flex flex-col gap-4 rounded-xl bg-(--deck-current) p-8 text-(--deck-current-foreground)">
          <p {...field(slide, "main.value")} className="font-heading text-[72px] leading-none font-bold tracking-tight tabular-nums">{slide.main.value}</p>
          <p {...field(slide, "main.label")} className="text-xl leading-snug font-medium text-pretty">{slide.main.label}</p>
        </div>
        <div className="grid gap-4" style={{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }}>
          {slide.items.map((item, index) => (
            <div key={index} className="flex flex-col justify-center gap-2 rounded-xl bg-card p-6 text-card-foreground">
              <p {...field(slide, `items.${index}.value`)} className="font-heading text-[40px] leading-none font-bold tracking-tight tabular-nums">{item.value}</p>
              <p {...field(slide, `items.${index}.label`)} className="text-base leading-snug text-pretty text-muted-foreground">{item.label}</p>
            </div>
          ))}
        </div>
      </div>
    </ContentSlide>
  )
}

export function Tags({ slide }: { slide: Resolved<"tags"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className="grid items-start gap-4" style={{ gridTemplateColumns: `repeat(${slide.groups.length}, minmax(0, 1fr))` }}>
        {slide.groups.map((group, index) => (
          <div key={index} className="flex flex-col gap-3 rounded-xl bg-card p-6 text-card-foreground">
            <p className="flex items-baseline gap-2">
              {group.value && <span {...field(slide, `groups.${index}.value`)} className="font-heading text-[40px] leading-none font-bold text-primary tabular-nums">{group.value}</span>}
              <span {...field(slide, `groups.${index}.heading`)} className="text-xl font-bold">{group.heading}</span>
            </p>
            {group.text && <p {...field(slide, `groups.${index}.text`)} className="text-base leading-snug text-pretty text-muted-foreground">{group.text}</p>}
            {group.label && <p {...field(slide, `groups.${index}.label`)} className="mt-2 text-sm font-semibold text-muted-foreground">{group.label}</p>}
            <ul className="flex flex-wrap gap-2">
              {group.tags.map((tag, tagIndex) => (
                <li key={tagIndex} {...field(slide, `groups.${index}.tags.${tagIndex}`)} className="min-w-11 rounded-md bg-(--deck-chip) px-3 py-1.5 text-center text-sm font-semibold tabular-nums">
                  {tag}
                </li>
              ))}
            </ul>
          </div>
        ))}
      </div>
    </ContentSlide>
  )
}
