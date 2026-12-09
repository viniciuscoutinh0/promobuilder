import { ChevronLeft, ChevronRight, LayoutGrid, Maximize, Minimize, Presentation } from "lucide-react"
import { useCallback, useEffect, useState } from "react"
import { Button } from "@/components/ui/button"
import { Downloads } from "@/deck/downloads"
import { FitToParent } from "@/deck/frame"
import { keyAction, openPresenterWindow, ownsInput } from "@/deck/navigation"
import { Overview } from "@/deck/overview"
import { SlideView } from "@/deck/slide"
import type { ResolvedSlide } from "@/deck/types"
import { useSlidePosition } from "@/deck/use-deck"

function useFullscreen() {
  const [fullscreen, setFullscreen] = useState(() => document.fullscreenElement !== null)
  useEffect(() => {
    const onChange = () => setFullscreen(document.fullscreenElement !== null)
    document.addEventListener("fullscreenchange", onChange)
    return () => document.removeEventListener("fullscreenchange", onChange)
  }, [])
  const toggle = useCallback(() => {
    // Refused where fullscreen is not allowed (an iframe without allow="fullscreen"): nothing to do.
    const ignore = () => {}
    if (document.fullscreenElement) document.exitFullscreen().catch(ignore)
    else document.documentElement.requestFullscreen?.().catch(ignore)
  }, [])
  return { fullscreen, toggle }
}

/** The deck on screen: one slide at a time, keyboard and click to move, overview and presenter window. */
export function Viewer({ slides, dataDate, title }: { slides: ResolvedSlide[]; dataDate: string; title: string }) {
  const { index, goTo } = useSlidePosition(slides.length)
  const [overview, setOverview] = useState(false)
  const { fullscreen, toggle } = useFullscreen()

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if (event.altKey || event.ctrlKey || event.metaKey) return
      if (ownsInput(event.target, event.key)) return
      const action = keyAction(event.key)
      if (action === null) return
      // Escape leaves fullscreen by itself; it closes the overview only when the overview is open.
      if (event.key === "Escape" && !overview) return
      event.preventDefault()
      if (action === "next") goTo(index + 1)
      if (action === "previous") goTo(index - 1)
      if (action === "first") goTo(0)
      if (action === "last") goTo(slides.length - 1)
      if (action === "overview") setOverview((open) => !open)
      if (action === "fullscreen") toggle()
      if (action === "presenter") openPresenterWindow(index)
    }
    window.addEventListener("keydown", onKey)
    return () => window.removeEventListener("keydown", onKey)
  }, [goTo, index, overview, slides.length, toggle])

  if (overview) {
    return (
      <Overview
        slides={slides}
        dataDate={dataDate}
        current={index}
        onPick={(picked) => {
          goTo(picked)
          setOverview(false)
        }}
      />
    )
  }

  return (
    <main className="group/deck relative h-dvh bg-pf-grafite">
      <h1 className="sr-only">Apresentação</h1>
      {/* A click on the slide moves on, like a clicker, unless it lands on a control of a custom slide. */}
      <div className="size-full" onClick={(event) => !ownsInput(event.target) && goTo(index + 1)}>
        <FitToParent>
          <SlideView slide={slides[index]} number={index + 1} count={slides.length} dataDate={dataDate} />
        </FitToParent>
      </div>
      <nav
        aria-label="Controles da apresentação"
        className="absolute end-4 bottom-4 flex items-center gap-1 rounded-lg bg-background/90 p-1 opacity-0 shadow-lg ring-1 ring-foreground/10 transition-opacity duration-200 group-hover/deck:opacity-100 focus-within:opacity-100 [@media(hover:none)]:opacity-100"
      >
        <Button variant="ghost" size="icon-sm" aria-label="Slide anterior" disabled={index === 0} onClick={() => goTo(index - 1)}>
          <ChevronLeft />
        </Button>
        <span className="min-w-14 text-center text-sm text-muted-foreground tabular-nums" aria-live="polite">
          {index + 1} / {slides.length}
        </span>
        <Button variant="ghost" size="icon-sm" aria-label="Próximo slide" disabled={index === slides.length - 1} onClick={() => goTo(index + 1)}>
          <ChevronRight />
        </Button>
        <Button variant="ghost" size="icon-sm" aria-label="Visão geral (O)" title="Visão geral (O)" onClick={() => setOverview(true)}>
          <LayoutGrid />
        </Button>
        <Button variant="ghost" size="icon-sm" aria-label="Tela do apresentador (P)" title="Tela do apresentador (P)" onClick={() => openPresenterWindow(index)}>
          <Presentation />
        </Button>
        <Downloads title={title} />
        <Button variant="ghost" size="icon-sm" aria-label={fullscreen ? "Sair da tela cheia (F)" : "Tela cheia (F)"} title={fullscreen ? "Sair da tela cheia (F)" : "Tela cheia (F)"} onClick={toggle}>
          {fullscreen ? <Minimize /> : <Maximize />}
        </Button>
      </nav>
    </main>
  )
}
