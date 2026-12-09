// A deck has one theme for every slide, chosen in src/deck.ts (light unless DESIGN.md asks for dark).
// data-tema on <html> is read by the dark selectors of index.css and design-tokens.css.
export type Theme = "claro" | "escuro"

export const DARK_SELECTOR = '[data-tema="escuro"]'

export function applyTheme(theme: Theme) {
  document.documentElement.setAttribute("data-tema", theme)
}
