import { Spinner } from "@/components/ui/spinner"
import deck from "@/deck"
import { ExportView } from "@/deck/export"
import { isExportPage } from "@/deck/export-data"
import { PresenterWindow } from "@/deck/presenter-window"
import { useLoadedDeck } from "@/deck/use-deck"
import { Viewer } from "@/deck/viewer"

// The presenter window is this same page with ?apresentador in the address.
const isPresenterWindow = new URLSearchParams(window.location.search).has("apresentador")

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

  if (loaded.slides.length === 0) {
    return (
      <main className="flex h-dvh items-center justify-center bg-background text-muted-foreground">
        A apresentação ainda não tem slides.
      </main>
    )
  }

  if (isExportPage()) return <ExportView deck={deck} slides={loaded.slides} dataDate={loaded.dataDate} />

  return isPresenterWindow ? (
    <PresenterWindow slides={loaded.slides} dataDate={loaded.dataDate} />
  ) : (
    <Viewer slides={loaded.slides} dataDate={loaded.dataDate} title={deck.title} />
  )
}

export default App
