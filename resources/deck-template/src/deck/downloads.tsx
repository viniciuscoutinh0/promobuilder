// The download buttons of the published deck. Managed by the platform: do not edit.
import { Download } from "lucide-react"
import { useEffect, useState } from "react"
import { Button } from "@/components/ui/button"
import { Spinner } from "@/components/ui/spinner"
import { downloadDeck, exportFormats, type ExportFormat } from "@/deck/download"

const LABELS: Record<ExportFormat, string> = { pptx: ".pptx", pdf: "PDF" }

export function Downloads({ title }: { title: string }) {
  const [formats, setFormats] = useState<ExportFormat[]>([])
  const [working, setWorking] = useState<ExportFormat | null>(null)
  const [message, setMessage] = useState("")

  useEffect(() => {
    let active = true
    exportFormats()
      .then((available) => active && setFormats(available))
      .catch(() => {})
    return () => {
      active = false
    }
  }, [])

  if (formats.length === 0) return null

  const download = (format: ExportFormat) => {
    setWorking(format)
    setMessage(`Gerando ${LABELS[format]}…`)
    downloadDeck(format, `${title}.${format}`)
      .then(() => setMessage(""))
      .catch((error: Error) => setMessage(error.message))
      .finally(() => setWorking(null))
  }

  return (
    <>
      {formats.map((format) => (
        <Button
          key={format}
          variant="ghost"
          size="sm"
          disabled={working !== null}
          aria-label={`Baixar ${LABELS[format]}`}
          title={`Baixar ${LABELS[format]}`}
          onClick={() => download(format)}
        >
          {working === format ? <Spinner /> : <Download />}
          {LABELS[format]}
        </Button>
      ))}
      <span className="max-w-64 truncate px-1 text-sm text-muted-foreground empty:hidden" role="status" title={message}>
        {message}
      </span>
    </>
  )
}
