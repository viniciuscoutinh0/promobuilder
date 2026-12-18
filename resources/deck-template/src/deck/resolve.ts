import contract from "@/deck/contract.json"
import { isHero } from "@/deck/look"
import type { ChartSlide, DataSource, NumbersSlide, ResolvedSlide, Rows, Slide, TableSlide, Tone } from "@/deck/types"
import type { Theme } from "@/lib/theme"

/** Most rows a table slide shows; the rest continue on the next slides. */
export const MAX_TABLE_ROWS = contract.limits.tableRows

/** A slide before its position in deck.slides and its background are known. */
type Unplaced = ResolvedSlide extends infer S ? (S extends unknown ? Omit<S, "source" | "tone"> : never) : never

/** The slide's background: its own, else red on the cover and closing, black on a section, the deck's theme elsewhere. */
export function toneOf(slide: Slide, theme: Theme = "claro"): Tone {
  if (slide.tone) return slide.tone
  if (isHero(slide.layout)) return "vermelho"
  if (slide.layout === "section") return "escuro"
  return theme
}

/** Gateway refusals a viewer can act on (ADR 0025), by error code; the others keep the gateway's message. */
const READER_REASONS: Record<string, string> = {
  source_app_no_access: "Você não tem acesso ao app de onde vêm estes dados: peça acesso ao dono do app.",
  source_app_not_published: "O app de onde vêm estes dados ainda não foi publicado.",
  sign_in_required: "Entre para ver estes dados: eles vêm de um app que pede login.",
}

function failure(slide: { title: string; notes?: string }, error: unknown): Unplaced {
  const code = error instanceof Error && "code" in error ? String(error.code) : ""
  const detail = READER_REASONS[code] ?? (error instanceof Error ? error.message : String(error))
  return { layout: "error", title: slide.title, message: `Não foi possível carregar os dados deste slide. ${detail}`.trim(), notes: slide.notes }
}

/** A table of more than MAX_TABLE_ROWS rows becomes one slide per page, same title and columns. */
function paginateTable(slide: Extract<Unplaced, { layout: "table" }>): Unplaced[] {
  if (slide.data.length <= MAX_TABLE_ROWS) return [slide]
  const count = Math.ceil(slide.data.length / MAX_TABLE_ROWS)
  return Array.from({ length: count }, (_, index) => ({
    ...slide,
    data: slide.data.slice(index * MAX_TABLE_ROWS, (index + 1) * MAX_TABLE_ROWS),
    page: { index: index + 1, count },
    firstRow: index * MAX_TABLE_ROWS,
  }))
}

async function load<T>(source: DataSource<T>): Promise<T> {
  return typeof source === "function" ? (source as () => Promise<T>)() : source
}

async function loadSlide(slide: NumbersSlide | ChartSlide | TableSlide): Promise<Unplaced[]> {
  switch (slide.layout) {
    case "numbers":
      // Loaded indicators skip the build's validation: past the limit they are left out.
      return [{ ...slide, kpis: (await load(slide.kpis)).slice(0, contract.limits.kpis) }]
    case "chart":
      return [{ ...slide, data: await load<Rows>(slide.data) }]
    case "table":
      return paginateTable({ ...slide, data: await load<Rows>(slide.data) })
  }
}

async function resolveSlide(slide: Slide): Promise<Unplaced[]> {
  if (slide.layout !== "numbers" && slide.layout !== "chart" && slide.layout !== "table") return [slide]
  try {
    return await loadSlide(slide)
  } catch (error) {
    // One slide whose data failed must not take the whole deck down.
    return [failure(slide, error)]
  }
}

/**
 * Loads the data of every slide at once, so the slide count (with the table pages) is known before
 * the deck shows and stays the same while presenting.
 */
export async function resolveSlides(slides: Slide[], theme?: Theme): Promise<ResolvedSlide[]> {
  const resolved = await Promise.all(
    slides.map(async (slide, source) => (await resolveSlide(slide)).map((item) => ({ ...item, source, tone: toneOf(slide, theme) }) as ResolvedSlide)),
  )
  return resolved.flat()
}
