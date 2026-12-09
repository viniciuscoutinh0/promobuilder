import type { DataSource, ResolvedSlide, Rows, Slide } from "@/deck/types"

/** Most rows a table slide shows; the rest continue on the next slides. */
export const MAX_TABLE_ROWS = 12

async function load<T>(source: DataSource<T>): Promise<T> {
  return typeof source === "function" ? (source as () => Promise<T>)() : source
}

function failure(slide: Slide, error: unknown): ResolvedSlide {
  const title = "title" in slide && slide.title ? slide.title : "Slide"
  const detail = error instanceof Error ? error.message : String(error)
  // "Slide" is made up: it has no field in deck.ts to edit.
  return { layout: "error", title, untitled: !("title" in slide && slide.title), message: `Não foi possível carregar os dados deste slide. ${detail}`.trim(), notes: slide.notes }
}

/** A table of more than MAX_TABLE_ROWS rows becomes one slide per page, same title and columns. */
export function paginateTable(slide: Extract<ResolvedSlide, { layout: "table" }>): ResolvedSlide[] {
  if (slide.data.length <= MAX_TABLE_ROWS) return [slide]
  const count = Math.ceil(slide.data.length / MAX_TABLE_ROWS)
  return Array.from({ length: count }, (_, index) => ({
    ...slide,
    data: slide.data.slice(index * MAX_TABLE_ROWS, (index + 1) * MAX_TABLE_ROWS),
    page: { index: index + 1, count },
    firstRow: index * MAX_TABLE_ROWS,
  }))
}

async function resolveSlide(slide: Slide): Promise<ResolvedSlide[]> {
  try {
    switch (slide.layout) {
      case "numbers":
        return [{ ...slide, kpis: await load(slide.kpis) }]
      case "chart":
        return [{ ...slide, data: await load<Rows>(slide.data) }]
      case "table":
        return paginateTable({ ...slide, data: await load<Rows>(slide.data) })
      default:
        return [slide]
    }
  } catch (error) {
    // One slide whose data failed must not take the whole deck down.
    return [failure(slide, error)]
  }
}

/**
 * Loads the data of every slide at once, so the slide count (with the table pages) is known before
 * the deck shows and stays the same while presenting.
 */
export async function resolveSlides(slides: Slide[]): Promise<ResolvedSlide[]> {
  const resolved = await Promise.all(slides.map(async (slide, source) => (await resolveSlide(slide)).map((item) => ({ ...item, source }))))
  return resolved.flat()
}
