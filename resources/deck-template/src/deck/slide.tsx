import { CircleAlert } from "lucide-react"
import { field } from "@/deck/fields"
import { SlideFrame, SlideTitle } from "@/deck/frame"
import { Chart, DataTable, Numbers } from "@/deck/layouts/data"
import { Bullets, Closing, Comparison, Cover, Image, Quote, Section, TwoColumns } from "@/deck/layouts/text"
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
    case "image":
      return <Image slide={slide} />
    case "quote":
      return <Quote slide={slide} />
    case "closing":
      return <Closing slide={slide} />
    case "custom": {
      const Custom = slide.component
      return (
        <div className="flex flex-1 flex-col gap-10">
          {slide.title && <SlideTitle {...field(slide, "title")}>{slide.title}</SlideTitle>}
          <div className="min-h-0 flex-1" data-own-keys>
            <Custom />
          </div>
        </div>
      )
    }
    case "error":
      return (
        <div className="flex flex-1 flex-col gap-10">
          <SlideTitle {...(slide.untitled ? {} : field(slide, "title"))}>{slide.title}</SlideTitle>
          <p role="alert" className="flex max-w-4xl items-start gap-4 rounded-lg bg-pf-danger-bg p-8 text-2xl text-pf-danger-texto">
            <CircleAlert className="mt-1 size-7 shrink-0" aria-hidden="true" />
            {slide.message}
          </p>
        </div>
      )
  }
}

/** One slide of the deck at its design size (1280 × 720). */
export function SlideView({ slide, number, count, dataDate }: { slide: ResolvedSlide; number: number; count: number; dataDate: string }) {
  return (
    <SlideFrame number={number} count={count} dataDate={dataDate} logo={slide.layout !== "cover"}>
      <Body slide={slide} />
    </SlideFrame>
  )
}
