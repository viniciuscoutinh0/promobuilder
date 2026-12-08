import { useSyncExternalStore } from "react"
import { MoonIcon, SunIcon } from "lucide-react"
import { Button } from "@/components/ui/button"

// Apps are light. Dark exists only when the person asks for it, and then always with this switch:
// it sets data-tema on <html> and keeps the choice under "tema", which index.html reads before paint.
type Tema = "claro" | "escuro"

function subscribe(onChange: () => void) {
  const observer = new MutationObserver(onChange)
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ["data-tema"] })
  return () => observer.disconnect()
}

const currentTema = (): Tema => (document.documentElement.getAttribute("data-tema") === "escuro" ? "escuro" : "claro")

export function setTema(tema: Tema) {
  document.documentElement.setAttribute("data-tema", tema)
  try {
    localStorage.setItem("tema", tema)
  } catch {
    // Private mode: the choice lasts until the page closes.
  }
}

export function useTema(): Tema {
  return useSyncExternalStore(subscribe, currentTema, () => "claro" as const)
}

export function ThemeToggle({ className }: { className?: string }) {
  const tema = useTema()
  const next: Tema = tema === "escuro" ? "claro" : "escuro"

  return (
    <Button
      variant="ghost"
      size="icon"
      className={className}
      onClick={() => setTema(next)}
      aria-label={next === "escuro" ? "Usar tema escuro" : "Usar tema claro"}
      title={next === "escuro" ? "Tema escuro" : "Tema claro"}
    >
      {tema === "escuro" ? <SunIcon /> : <MoonIcon />}
    </Button>
  )
}
