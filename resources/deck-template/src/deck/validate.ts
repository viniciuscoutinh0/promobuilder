// The platform's rules for src/deck.ts (ADR 0015), checked by validate.test.ts on every build. The
// type check already refuses an unknown layout or a missing field; these are what types cannot say.
// Managed by the platform: do not edit.
import type { Deck, Slide } from "@/deck/types"

/** Most slides a deck may have. */
export const MAX_SLIDES = 40
/** Most indicators a "numbers" slide shows. */
export const MAX_KPIS = 4

const LAYOUTS = ["cover", "section", "bullets", "numbers", "chart", "table", "two-columns", "comparison", "image", "quote", "closing", "custom"]
const CHARTS = ["bar", "line", "area", "pie", "donut"]

const filled = (value: unknown) => typeof value === "string" && value.trim() !== ""

function textProblems(slide: Record<string, unknown>, fields: string[]): string[] {
  return fields.filter((field) => !filled(slide[field])).map((field) => `"${field}" is empty`)
}

function slideProblems(slide: Slide): string[] {
  const fields = slide as unknown as Record<string, unknown>
  if (!LAYOUTS.includes(slide.layout)) return [`layout "${String(slide.layout)}" does not exist; use one of ${LAYOUTS.join(", ")}`]

  switch (slide.layout) {
    case "cover":
    case "section":
    case "closing":
      return textProblems(fields, ["title"])
    case "bullets":
      return [
        ...textProblems(fields, ["title"]),
        ...(slide.bullets.length === 0 ? ['"bullets" is empty'] : []),
        ...(slide.bullets.some((bullet) => !filled(bullet)) ? ['"bullets" has an empty line'] : []),
      ]
    case "numbers":
      return [
        ...textProblems(fields, ["title"]),
        ...(Array.isArray(slide.kpis) && (slide.kpis.length === 0 || slide.kpis.length > MAX_KPIS) ? [`"kpis" must have 1 to ${MAX_KPIS} indicators`] : []),
      ]
    case "chart":
      return [
        ...textProblems(fields, ["title", "x"]),
        ...(!CHARTS.includes(slide.chart) ? [`chart "${String(slide.chart)}" does not exist; use one of ${CHARTS.join(", ")}`] : []),
        ...(slide.series.length === 0 ? ['"series" needs at least one series'] : []),
        ...(slide.series.some((series) => !filled(series.key) || !filled(series.label)) ? ['every series needs a "key" and a "label"'] : []),
      ]
    case "table":
      return [
        ...textProblems(fields, ["title"]),
        ...(slide.columns.length === 0 ? ['"columns" needs at least one column'] : []),
        ...(slide.columns.some((column) => !filled(column.key) || !filled(column.label)) ? ['every column needs a "key" and a "label"'] : []),
      ]
    case "two-columns":
      return textProblems(fields, ["title"])
    case "comparison":
      return [
        ...textProblems(fields, ["title"]),
        ...(!filled(slide.before.heading) || !filled(slide.after.heading) ? ['"before" and "after" need a "heading"'] : []),
      ]
    case "image":
      return [
        ...textProblems(fields, ["title", "alt"]),
        ...(!slide.image.startsWith("/") ? ['"image" must be a file in public/, written from the root, e.g. "/fotos/loja.jpg"'] : []),
      ]
    case "quote":
      return textProblems(fields, ["quote"])
    case "custom":
      return typeof slide.component === "function" ? [] : ['"component" must be a React component']
  }
}

/** Every problem of the deck, one line each; empty when it follows the rules. */
export function validateDeck(deck: Deck): string[] {
  const problems: string[] = []
  if (!filled(deck.title)) problems.push('the deck "title" is empty')
  if (deck.slides.length === 0) problems.push("the deck has no slides")
  if (deck.slides.length > MAX_SLIDES) problems.push(`the deck has ${deck.slides.length} slides; the limit is ${MAX_SLIDES}`)
  deck.slides.forEach((slide, index) => {
    for (const problem of slideProblems(slide)) problems.push(`slide ${index + 1} (${String(slide.layout)}): ${problem}`)
  })
  return problems
}
