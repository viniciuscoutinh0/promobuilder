// Visual Edits of the deck (ADR 0015): in the preview, each text of a layout carries the path of
// its value in src/deck.ts, so a click edits that string without the agent. The published deck
// and the export stay without marks.

const enabled = import.meta.env.VITE_PB_VISUAL_EDITS === "1"

// The paths the platform accepts: names and indexes ("data.3.loja_nome"). A column key with a
// space, hyphen or dot gets no mark: the click then has nothing to edit.
const PATH = /^[A-Za-z_][A-Za-z0-9_]{0,31}(\.(?:[A-Za-z_][A-Za-z0-9_]{0,31}|\d{1,4})){0,7}$/

/**
 * The mark of a slide's field: field(slide, "title"), field(slide, `bullets.${index}`).
 * Spread it on the element that shows only that text.
 */
export function field(slide: object, path: string, on = enabled): { "data-deck-field"?: string } {
  // Layouts get the slide typed as written in deck.ts; the resolved slide adds its position.
  const source = "source" in slide && typeof slide.source === "number" ? slide.source : undefined
  return on && source !== undefined && PATH.test(path) ? { "data-deck-field": `slides.${source}.${path}` } : {}
}
