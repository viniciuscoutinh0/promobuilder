import { useSyncExternalStore } from "react"
import { MoonIcon, SunIcon } from "lucide-react"
import { Button } from "@/components/ui/button"

// Apps are light. Dark exists only when the person asks for it, and then always with this switch.
// data-tema on <html> and the "tema" key are also read by index.html (before paint) and by the dark
// selectors of index.css and design-tokens.css: change them together.
type Theme = "claro" | "escuro"

const LABELS: Record<Theme, { action: string; title: string }> = {
  claro: { action: "Usar tema claro", title: "Tema claro" },
  escuro: { action: "Usar tema escuro", title: "Tema escuro" },
}

function subscribe(onChange: () => void) {
  const observer = new MutationObserver(onChange)
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ["data-tema"] })
  return () => observer.disconnect()
}

const currentTheme = (): Theme => (document.documentElement.getAttribute("data-tema") === "escuro" ? "escuro" : "claro")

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

export function ThemeToggle({ className }: { className?: string }) {
  const theme = useTheme()
  const next: Theme = theme === "escuro" ? "claro" : "escuro"

  return (
    <Button
      variant="ghost"
      size="icon"
      className={className}
      onClick={() => setTheme(next)}
      aria-label={LABELS[next].action}
      title={LABELS[next].title}
    >
      {theme === "escuro" ? <SunIcon /> : <MoonIcon />}
    </Button>
  )
}
