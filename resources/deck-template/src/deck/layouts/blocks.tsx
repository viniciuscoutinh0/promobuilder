import { ChevronRight } from "lucide-react"
import { Fragment } from "react"
import { field } from "@/deck/fields"
import { Panel } from "@/deck/frame"
import { ContentSlide } from "@/deck/layouts/text"
import { ordinal, statsPerRow, stepRole } from "@/deck/look"
import type { Resolved } from "@/deck/types"
import { cn } from "@/lib/utils"

const columns = (count: number) => ({ gridTemplateColumns: `repeat(${count}, minmax(0, 1fr))` })

export function Cards({ slide }: { slide: Resolved<"cards"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      {slide.text && <p {...field(slide, "text")} className="-mt-3 max-w-[920px] text-xl leading-snug text-pretty text-foreground/85">{slide.text}</p>}
      <div className="grid gap-4" style={columns(slide.items.length)}>
        {slide.items.map((card, index) => (
          <Panel key={index} current={slide.current === index + 1} className="flex min-w-0 flex-col gap-3 p-6">
            <div className="flex items-baseline justify-between gap-3">
              <span className="font-heading text-[32px] leading-none font-bold text-primary tabular-nums">{ordinal(index + 1)}</span>
              {card.meta && <span {...field(slide, `items.${index}.meta`)} className="text-base font-semibold text-muted-foreground">{card.meta}</span>}
            </div>
            <h3 {...field(slide, `items.${index}.title`)} className="font-heading text-[22px] leading-tight font-bold text-balance">{card.title}</h3>
            {card.text && <p {...field(slide, `items.${index}.text`)} className="text-base leading-snug text-pretty text-muted-foreground">{card.text}</p>}
          </Panel>
        ))}
      </div>
    </ContentSlide>
  )
}

export function Steps({ slide }: { slide: Resolved<"steps"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className="flex items-stretch gap-2">
        {slide.steps.map((step, index) => {
          const role = stepRole(index, slide.steps.length)
          return (
            <Fragment key={index}>
              {index > 0 && <ChevronRight className="size-6 shrink-0 self-center text-muted-foreground" aria-hidden="true" />}
              <Panel current={role === "result"} className="flex min-w-0 flex-1 flex-col gap-2 p-6">
                <p {...field(slide, `steps.${index}.value`)} className={cn("font-heading text-[44px] leading-tight font-bold tracking-tight whitespace-nowrap tabular-nums", role !== "start" && "text-primary")}>
                  {step.value}
                </p>
                <p {...field(slide, `steps.${index}.label`)} className="text-lg font-bold">{step.label}</p>
                {step.text && <p {...field(slide, `steps.${index}.text`)} className="text-base leading-snug text-muted-foreground">{step.text}</p>}
              </Panel>
            </Fragment>
          )
        })}
      </div>
    </ContentSlide>
  )
}

export function Stats({ slide }: { slide: Resolved<"stats"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className="grid grid-cols-[3fr_5fr] gap-4">
        <Panel current className="flex flex-col gap-4 p-8">
          <p {...field(slide, "main.value")} className="font-heading text-[72px] leading-none font-bold tracking-tight tabular-nums">{slide.main.value}</p>
          <p {...field(slide, "main.label")} className="text-xl leading-snug font-medium text-pretty">{slide.main.label}</p>
        </Panel>
        <div className="grid gap-4" style={columns(statsPerRow(slide.items.length))}>
          {slide.items.map((item, index) => (
            <Panel key={index} className="flex flex-col justify-center gap-2 p-6">
              <p {...field(slide, `items.${index}.value`)} className="font-heading text-[40px] leading-none font-bold tracking-tight tabular-nums">{item.value}</p>
              <p {...field(slide, `items.${index}.label`)} className="text-base leading-snug text-pretty text-muted-foreground">{item.label}</p>
            </Panel>
          ))}
        </div>
      </div>
    </ContentSlide>
  )
}

export function Tags({ slide }: { slide: Resolved<"tags"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className="grid items-start gap-4" style={columns(slide.groups.length)}>
        {slide.groups.map((group, index) => (
          <Panel key={index} className="flex flex-col gap-3 p-6">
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
          </Panel>
        ))}
      </div>
    </ContentSlide>
  )
}
