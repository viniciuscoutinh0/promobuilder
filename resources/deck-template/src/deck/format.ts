import type { Column, Deck, Kpi, NumberFormat } from "@/deck/types"

const options: Record<NumberFormat, Intl.NumberFormatOptions> = {
  number: { maximumFractionDigits: 1 },
  currency: { style: "currency", currency: "BRL" },
  percent: { style: "percent", maximumFractionDigits: 1 },
}

/**
 * A number as a slide writes it, in pt-BR. Percent values are fractions (0.12 is 12%). Money shows
 * cents only below R$ 1.000, and only when it has them. Compact writes large numbers short ("R$ 48,2 mi"), for headlines and
 * chart axes, where the full number does not fit.
 */
export function formatNumber(value: number, format: NumberFormat = "number", { compact = false } = {}): string {
  const short = compact && Math.abs(value) >= 10_000
  const cents = format === "currency" && !short && Math.abs(value) < 1000 && !Number.isInteger(value)
  return new Intl.NumberFormat("pt-BR", {
    ...options[format],
    ...(format === "currency" ? { minimumFractionDigits: cents ? 2 : 0, maximumFractionDigits: cents ? 2 : 0 } : {}),
    ...(short ? { notation: "compact", maximumFractionDigits: 1 } : {}),
  }).format(value)
}

/** A cell of a table or a label of a chart: numbers formatted, text as it is, empty for null. */
export function formatCell(value: string | number | null | undefined, format?: NumberFormat): string {
  if (value === null || value === undefined) return ""
  return typeof value === "number" ? formatNumber(value, format) : value
}

/** A change written with its sign: "+12%", "−3,5%", "0%". */
export function formatDelta(delta: number): string {
  const text = formatNumber(Math.abs(delta), "percent")
  if (delta > 0) return `+${text}`
  if (delta < 0) return `−${text}`
  return text
}

/** Whether the indicator's change is good news (true), bad news (false) or no change (null). */
export function kpiTone(kpi: Kpi): boolean | null {
  return kpi.delta === undefined || kpi.delta === 0 ? null : kpi.delta > 0 === (kpi.higherIsBetter ?? true)
}

/** Where a table column's text sits: numbers to the right unless the column says otherwise. */
export const columnAlign = (column: Column): "left" | "right" => column.align ?? (column.format ? "right" : "left")

const dateTime = new Intl.DateTimeFormat("pt-BR", { dateStyle: "short", timeStyle: "short" })

/** When the data on the slides was read, for the footer. */
export function formatDataDate(date: Date): string {
  return `Dados de ${dateTime.format(date)}`
}

/** The footer line of every slide: the deck's own, or Promofarma and the title, then when the data was read. */
export function footerLine(deck: Pick<Deck, "title" | "footer">, dataDate: string): string {
  return [deck.footer?.trim() || `Promofarma · ${deck.title}`, dataDate].filter(Boolean).join(" · ")
}

/** Elapsed time as "12:05", or "1:02:05" past an hour. */
export function formatElapsed(totalSeconds: number): string {
  const hours = Math.floor(totalSeconds / 3600)
  const minutes = Math.floor((totalSeconds % 3600) / 60)
  const seconds = totalSeconds % 60
  const pad = (value: number) => String(value).padStart(2, "0")
  return hours > 0 ? `${hours}:${pad(minutes)}:${pad(seconds)}` : `${pad(minutes)}:${pad(seconds)}`
}
