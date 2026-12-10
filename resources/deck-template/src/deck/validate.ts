// The platform's rules for src/deck.ts (ADR 0015), checked by validate.test.ts on every build: what
// types cannot say.
import contract from "@/deck/contract.json"
import { CHARTS, LAYOUTS, type Deck, type Slide } from "@/deck/types"

export const MAX_SLIDES = contract.limits.slides
export const MAX_KPIS = contract.limits.kpis

const filled = (value: unknown) => typeof value === "string" && value.trim() !== ""

function textProblems(slide: Record<string, unknown>, fields: string[]): string[] {
  return fields.filter((field) => !filled(slide[field])).map((field) => `"${field}" is empty`)
}

function slideProblems(slide: Slide): string[] {
  const fields = slide as unknown as Record<string, unknown>
  // Also for a deck built in code, which the type check cannot follow.
  if (!(LAYOUTS as readonly string[]).includes(slide.layout)) return [`layout "${String(slide.layout)}" does not exist; use one of ${LAYOUTS.join(", ")}`]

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
        ...(!(CHARTS as readonly string[]).includes(slide.chart) ? [`chart "${String(slide.chart)}" does not exist; use one of ${CHARTS.join(", ")}`] : []),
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
        ...(!/^\/(?!\/)/.test(slide.image) ? ['"image" must be a file in public/, written from the root, e.g. "/fotos/loja.jpg"'] : []),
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
