import { CircleAlert } from "lucide-react"
import { SlideFrame } from "@/deck/frame"
import { isHero } from "@/deck/look"
import { Cards, Stats, Steps, Tags } from "@/deck/layouts/blocks"
import { Chart, DataTable, Numbers } from "@/deck/layouts/data"
import { Bullets, Closing, Comparison, Cover, Heading, Image, Quote, Section, TwoColumns } from "@/deck/layouts/text"
import "@/deck/tones.css"
import type { ResolvedSlide } from "@/deck/types"

function Body({ slide }: { slide: ResolvedSlide }) {
  switch (slide.layout) {
    case "cover":
      return <Cover slide={slide} />
    case "section":
      return <Section slide={slide} />
    case "bullets":
      return <Bullets slide={slide} />
    case "numbers":
      return <Numbers slide={slide} />
    case "chart":
      return <Chart slide={slide} />
    case "table":
      return <DataTable slide={slide} />
    case "two-columns":
      return <TwoColumns slide={slide} />
    case "comparison":
      return <Comparison slide={slide} />
    case "cards":
      return <Cards slide={slide} />
    case "steps":
      return <Steps slide={slide} />
    case "stats":
      return <Stats slide={slide} />
    case "tags":
      return <Tags slide={slide} />
    case "image":
      return <Image slide={slide} />
    case "quote":
      return <Quote slide={slide} />
    case "closing":
      return <Closing slide={slide} />
    case "custom": {
      const Custom = slide.component
      return (
        <div className="flex flex-1 flex-col gap-7">
          {slide.title && <Heading slide={slide} title={slide.title} />}
          <div className="min-h-0 flex-1" data-own-keys>
            <Custom />
          </div>
        </div>
      )
    }
    case "error":
      return (
        <div className="flex flex-1 flex-col gap-7">
          {slide.title && <Heading slide={slide} title={slide.title} />}
          <p role="alert" className="flex max-w-4xl items-start gap-4 rounded-xl bg-(--deck-error) p-8 text-2xl text-(--deck-error-foreground)">
            <CircleAlert className="mt-1 size-7 shrink-0" aria-hidden="true" />
            {slide.message}
          </p>
        </div>
      )
  }
}

/** One slide of the deck at its design size. */
export function SlideView({ slide, number, count, footer }: { slide: ResolvedSlide; number: number; count: number; footer: string }) {
  return (
    <SlideFrame tone={slide.tone} hero={isHero(slide.layout)} number={number} count={count} footer={footer}>
      <Body slide={slide} />
    </SlideFrame>
  )
}
