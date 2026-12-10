// Visual Edits of the deck (ADR 0015): in the preview, each text of a layout carries the path of
// its value in src/deck.ts, so a click edits that string without the agent. The published deck
// and the export stay without marks.
import contract from "@/deck/contract.json"
import type { ResolvedSlide } from "@/deck/types"

// Set by the platform's build config for preview builds only.
const enabled = import.meta.env.VITE_PB_VISUAL_EDITS === "1"

// The paths the platform accepts: names and indexes ("slides.3.data.0.loja_nome"). A column key
// with a space, hyphen or dot gets no mark: the click then has nothing to edit.
const PATH = new RegExp(contract.field.pattern)

/** The mark of a field of the slide, by its path inside the slide. */
export function fieldMark(source: number, path: string): Record<string, string> {
  const full = `slides.${source}.${path}`
  return PATH.test(full) ? { [contract.field.attribute]: full } : {}
}

/**
 * The mark of a slide's field: field(slide, "title"), field(slide, `bullets.${index}`).
 * Spread it on the element that shows only that text.
 */
export function field(slide: Pick<ResolvedSlide, "source">, path: string): Record<string, string> {
  return enabled ? fieldMark(slide.source, path) : {}
}
