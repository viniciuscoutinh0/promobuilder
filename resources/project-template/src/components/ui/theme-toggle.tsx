import { MoonIcon, SunIcon } from "lucide-react"
import { Button } from "@/components/ui/button"
import { setTheme, useTheme, type Theme } from "@/lib/theme"

const LABELS: Record<Theme, { action: string; title: string }> = {
  claro: { action: "Usar tema claro", title: "Tema claro" },
  escuro: { action: "Usar tema escuro", title: "Tema escuro" },
}

export function ThemeToggle({ className }: { className?: string }) {
  const theme = useTheme()
  const next: Theme = theme === "escuro" ? "claro" : "escuro"

  return (
    <Button variant="ghost" size="icon" className={className} onClick={() => setTheme(next)} aria-label={LABELS[next].action} title={LABELS[next].title}>
      {theme === "escuro" ? <SunIcon /> : <MoonIcon />}
    </Button>
  )
}
