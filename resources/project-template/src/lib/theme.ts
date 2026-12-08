import { useSyncExternalStore } from "react"

// Apps are light. Dark exists only when the person asks for it, and then always with ThemeToggle.
// data-tema on <html> and the "tema" key are also read by index.html (before paint) and by the dark
// selectors of index.css and design-tokens.css: change them together.
export type Theme = "claro" | "escuro"

export const DARK_SELECTOR = '[data-tema="escuro"]'

function subscribe(onChange: () => void) {
  const observer = new MutationObserver(onChange)
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ["data-tema"] })
  return () => observer.disconnect()
}

const currentTheme = (): Theme => (document.documentElement.matches(DARK_SELECTOR) ? "escuro" : "claro")

export function setTheme(theme: Theme) {
  document.documentElement.setAttribute("data-tema", theme)
  try {
    localStorage.setItem("tema", theme)
  } catch {
    // Private mode: the choice lasts until the page closes.
  }
}

export function useTheme(): Theme {
  return useSyncExternalStore(subscribe, currentTheme, () => "claro" as const)
}
