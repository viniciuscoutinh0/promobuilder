// Download of the published deck as .pptx or PDF (ADR 0016): the platform exports it on the server,
// as the person who asks. Managed by the platform: do not edit.
import contract from "@/deck/contract.json"

export type ExportFormat = keyof typeof contract.export.formats

// The platform ends every export, done or failed, so the page asks until it hears which.
type ExportStatus = { id: string; status: "queued" | "running" | "done" | "failed"; message?: string }

const headers = { Accept: "application/json", "X-PromoBuilder": "1" }
const POLL_MS = 1000

async function json<T>(response: Response): Promise<T> {
  if (!response.ok) throw new Error("Não foi possível baixar a apresentação. Tente de novo.")
  return (await response.json()) as T
}

/** The formats the deck may be downloaded in; none where downloads do not exist (the preview). */
export async function exportFormats(): Promise<ExportFormat[]> {
  const response = await fetch("/_api/exports", { credentials: "same-origin", headers })
  if (!response.ok) return []
  return ((await response.json()) as { formats: ExportFormat[] }).formats
}

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

/** Asks for the export, waits for it and saves the file. */
export async function downloadDeck(format: ExportFormat, fallbackName: string): Promise<void> {
  let status = await json<ExportStatus>(
    await fetch("/_api/exports", {
      method: "POST",
      credentials: "same-origin",
      headers: { ...headers, "Content-Type": "application/json" },
      body: JSON.stringify({ format }),
    }),
  )

  while (status.status === "queued" || status.status === "running") {
    await wait(POLL_MS)
    status = await json<ExportStatus>(await fetch(`/_api/exports/${status.id}`, { credentials: "same-origin", headers }))
  }

  if (status.status === "failed") throw new Error(status.message ?? "Não foi possível exportar a apresentação.")

  const file = await fetch(`/_api/exports/${status.id}/file`, { credentials: "same-origin", headers })
  if (!file.ok) throw new Error("O arquivo da apresentação expirou. Tente de novo.")

  const url = URL.createObjectURL(await file.blob())
  const link = document.createElement("a")
  link.href = url
  link.download = downloadName(file.headers.get("Content-Disposition"), fallbackName)
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

/** The file name of a download, from the answer's Content-Disposition, or the fallback. */
export function downloadName(disposition: string | null, fallback: string): string {
  const encoded = disposition?.match(/filename\*=UTF-8''([^;]+)/i)?.[1]
  if (encoded) {
    try {
      return decodeURIComponent(encoded)
    } catch {
      return fallback
    }
  }
  return disposition?.match(/filename="([^"]+)"/i)?.[1] ?? fallback
}
