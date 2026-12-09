import { ChevronLeft, ChevronRight, Pause, Play, RotateCcw } from "lucide-react"
import { useEffect, useState } from "react"
import { Button } from "@/components/ui/button"
import { FitToParent } from "@/deck/frame"
import { formatElapsed } from "@/deck/format"
import { keyAction, ownsInput } from "@/deck/navigation"
import { SlideView } from "@/deck/slide"
import type { ResolvedSlide } from "@/deck/types"
import { useSlidePosition } from "@/deck/use-deck"

function useTimer() {
  const [elapsed, setElapsed] = useState(0)
  const [running, setRunning] = useState(true)
  useEffect(() => {
    if (!running) return
    const timer = window.setInterval(() => setElapsed((seconds) => seconds + 1), 1000)
    return () => window.clearInterval(timer)
  }, [running])
  return { elapsed, running, toggle: () => setRunning((value) => !value), reset: () => setElapsed(0) }
}

function useClock() {
  const [now, setNow] = useState(() => new Date())
  useEffect(() => {
    const timer = window.setInterval(() => setNow(new Date()), 10_000)
    return () => window.clearInterval(timer)
  }, [])
  return now.toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" })
}

/** The presenter's own window: the current slide, the next one, the notes and a timer. */
export function PresenterWindow({ slides, dataDate }: { slides: ResolvedSlide[]; dataDate: string }) {
  const { index, goTo } = useSlidePosition(slides.length)
  const timer = useTimer()
  const clock = useClock()
  const next = slides[index + 1]

  useEffect(() => {
    document.title = "Tela do apresentador"
    const onKey = (event: KeyboardEvent) => {
      if (event.altKey || event.ctrlKey || event.metaKey) return
      if (ownsInput(event.target, event.key)) return
      const action = keyAction(event.key)
      if (action === "next") goTo(index + 1)
      else if (action === "previous") goTo(index - 1)
      else if (action === "first") goTo(0)
      else if (action === "last") goTo(slides.length - 1)
      else return
      event.preventDefault()
    }
    window.addEventListener("keydown", onKey)
    return () => window.removeEventListener("keydown", onKey)
  }, [goTo, index, slides.length])

  return (
    <main className="grid h-dvh grid-cols-[3fr_2fr] grid-rows-[auto_1fr] gap-4 bg-pf-grafite p-4 text-white">
      <h1 className="sr-only">Tela do apresentador</h1>
      <header className="col-span-2 flex items-center gap-4">
        <div className="flex items-center gap-1">
          <span className="font-heading text-4xl font-semibold tabular-nums" aria-label="Tempo de apresentação">
            {formatElapsed(timer.elapsed)}
          </span>
          <Button variant="ghost" size="icon-sm" className="text-white hover:bg-white/10 hover:text-white" aria-label={timer.running ? "Pausar o tempo" : "Continuar o tempo"} onClick={timer.toggle}>
            {timer.running ? <Pause /> : <Play />}
          </Button>
          <Button variant="ghost" size="icon-sm" className="text-white hover:bg-white/10 hover:text-white" aria-label="Zerar o tempo" onClick={timer.reset}>
            <RotateCcw />
          </Button>
        </div>
        <span className="text-lg text-white/70 tabular-nums">{clock}</span>
        <div className="ms-auto flex items-center gap-2">
          <Button variant="ghost" size="icon-sm" className="text-white hover:bg-white/10 hover:text-white" aria-label="Slide anterior" disabled={index === 0} onClick={() => goTo(index - 1)}>
            <ChevronLeft />
          </Button>
          <span className="min-w-16 text-center text-lg tabular-nums" aria-live="polite">
            {index + 1} / {slides.length}
          </span>
          <Button variant="ghost" size="icon-sm" className="text-white hover:bg-white/10 hover:text-white" aria-label="Próximo slide" disabled={index === slides.length - 1} onClick={() => goTo(index + 1)}>
            <ChevronRight />
          </Button>
        </div>
      </header>

      <section aria-label="Slide atual" className="min-h-0 overflow-hidden rounded-md">
        <FitToParent>
          <SlideView slide={slides[index]} number={index + 1} count={slides.length} dataDate={dataDate} />
        </FitToParent>
      </section>

      <div className="flex min-h-0 flex-col gap-4">
        <section aria-label="Próximo slide" className="flex flex-col gap-2">
          <h2 className="text-sm font-medium tracking-wide text-white/60 uppercase">Próximo</h2>
          <div className="aspect-video overflow-hidden rounded-md">
            {next ? (
              <FitToParent>
                <SlideView slide={next} number={index + 2} count={slides.length} dataDate={dataDate} />
              </FitToParent>
            ) : (
              <p className="flex size-full items-center justify-center bg-white/5 text-white/60">Fim da apresentação</p>
            )}
          </div>
        </section>
        <section aria-label="Notas" className="flex min-h-0 flex-1 flex-col gap-2">
          <h2 className="text-sm font-medium tracking-wide text-white/60 uppercase">Notas</h2>
          <div className="min-h-0 flex-1 overflow-y-auto rounded-md bg-white/5 p-4 text-xl leading-relaxed whitespace-pre-line">
            {slides[index].notes ?? <span className="text-white/50">Sem notas neste slide.</span>}
          </div>
        </section>
      </div>
    </main>
  )
}
