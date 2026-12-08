import { MoonIcon, SunIcon } from "lucide-react"
import { Button } from "@/components/ui/button"
import { setTheme, useTheme, type Theme } from "@/lib/theme"

const LABELS: Record<Theme, string> = { claro: "Usar tema claro", escuro: "Usar tema escuro" }

export function ThemeToggle({ className }: { className?: string }) {
  const theme = useTheme()
  const next: Theme = theme === "escuro" ? "claro" : "escuro"

  return (
    <Button variant="ghost" size="icon" className={className} onClick={() => setTheme(next)} aria-label={LABELS[next]} title={LABELS[next]}>
      {theme === "escuro" ? <SunIcon /> : <MoonIcon />}
    </Button>
  )
}
