import { Spinner } from "@/components/ui/spinner"
import deck from "@/deck"
import { ExportView } from "@/deck/export"
import { isExportPage } from "@/deck/export-data"
import { PRESENTER_QUERY } from "@/deck/navigation"
import { PresenterWindow } from "@/deck/presenter-window"
import { useLoadedDeck } from "@/deck/use-deck"
import { Viewer } from "@/deck/viewer"

const isPresenterWindow = new URLSearchParams(window.location.search).has(PRESENTER_QUERY)

const App = () => {
  const loaded = useLoadedDeck(deck)

  if (loaded.status === "loading") {
    return (
      <main className="flex h-dvh items-center justify-center gap-3 bg-background text-muted-foreground">
        <Spinner className="size-5" />
        Carregando a apresentação…
      </main>
    )
  }

  // Before the empty deck: the exporter waits for the export view, slides or not.
  if (isExportPage()) return <ExportView deck={deck} slides={loaded.slides} dataDate={loaded.dataDate} />

  if (loaded.slides.length === 0) {
    return (
      <main className="flex h-dvh items-center justify-center bg-background text-muted-foreground">
        A apresentação ainda não tem slides.
      </main>
    )
  }

  return isPresenterWindow ? (
    <PresenterWindow slides={loaded.slides} dataDate={loaded.dataDate} />
  ) : (
    <Viewer slides={loaded.slides} dataDate={loaded.dataDate} title={deck.title} />
  )
}

export default App
