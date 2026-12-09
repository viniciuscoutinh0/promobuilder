// Download of the published deck as .pptx or PDF (ADR 0016): the platform exports it on the server,
// as the person who asks. Managed by the platform: do not edit.
import { downloadName } from "@/deck/export-data"

export type ExportFormat = "pptx" | "pdf"

type ExportStatus = { id: string; status: "queued" | "running" | "done" | "failed"; message?: string }

const headers = { Accept: "application/json", "X-PromoBuilder": "1" }
const POLL_MS = 1000
// The platform gives up on an export after 120 s; past this the page stops asking.
const MAX_POLLS = 180

async function json<T>(response: Response): Promise<T> {
  const payload = await response.json().catch(() => null)
  if (!response.ok) throw new Error(payload?.error?.message ?? "Não foi possível baixar a apresentação.")
  return payload as T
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

  for (let polls = 0; status.status === "queued" || status.status === "running"; polls++) {
    if (polls >= MAX_POLLS) throw new Error("A exportação está demorando demais. Tente de novo.")
    await wait(POLL_MS)
    status = await json<ExportStatus>(await fetch(`/_api/exports/${status.id}`, { credentials: "same-origin", headers }))
  }

  if (status.status === "failed") throw new Error(status.message ?? "Não foi possível exportar a apresentação.")

  const file = await fetch(`/_api/exports/${status.id}/file`, { credentials: "same-origin", headers: { "X-PromoBuilder": "1" } })
  if (!file.ok) throw new Error("O arquivo da apresentação expirou. Tente de novo.")

  const url = URL.createObjectURL(await file.blob())
  const link = document.createElement("a")
  link.href = url
  link.download = downloadName(file.headers.get("Content-Disposition"), fallbackName)
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}
