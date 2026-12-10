// How a slide looks, decided once: the layouts draw from these answers, and deckExport hands them to
// the exporter, which draws the same .pptx without deciding again (ADR 0016, ADR 0018).
// Managed by the platform: do not edit.
import contract from "@/deck/contract.json"
import type { ChartSlide, ResolvedSlide, Rows, Tone } from "@/deck/types"

/** The cover and closing open and close the deck: larger corner shapes, red by default. */
export const isHero = (layout: ResolvedSlide["layout"]): boolean => layout === "cover" || layout === "closing"

/** The seal's logo: red on the white seal of a red slide, white on the red seal elsewhere. */
export const sealWordmark = (tone: Tone): "red" | "white" => (tone === "vermelho" ? "red" : "white")

/** A card's or section's number as the slide writes it: 01, 02… */
export const ordinal = (number: number): string => String(number).padStart(2, "0")

// Columns and value size (px) by how many indicators sit side by side, up to the contract's limit:
// one alone takes half the row, and the more cards, the smaller the number, so "R$ 48,2 mi" fits.
const KPI_LAYOUTS = [
  { perRow: 2, valueSize: 60 },
  { perRow: 2, valueSize: 60 },
  { perRow: 3, valueSize: 48 },
  { perRow: 4, valueSize: 40 },
]

export function kpiLayout(count: number): { perRow: number; valueSize: number } {
  return KPI_LAYOUTS[Math.min(Math.max(count, 1), KPI_LAYOUTS.length) - 1]
}

/** The stats beside the main number: two per row from three on, else one per row. */
export const statsPerRow = (count: number): number => (count > 2 ? 2 : 1)

/** A table page's title: the slide's, with the page when the table continues on other slides. */
export const pageTitle = (slide: { title: string; page?: { index: number; count: number } }): string =>
  slide.page ? `${slide.title} (${slide.page.index}/${slide.page.count})` : slide.title

/** A step's part in the chain: where it starts, a step between, or the result it leads to. */
export type StepRole = "start" | "step" | "result"

export function stepRole(index: number, count: number): StepRole {
  if (index === count - 1) return "result"
  return index === 0 ? "start" : "step"
}

/** Row height (px) of a table page: shorter rows and smaller text on a long page, so it fits above the footer. */
export function tableRows(count: number): { height: number; compact: boolean } {
  const { rowHeight, compactRowHeight, compactFrom } = contract.table
  const compact = count >= compactFrom
  return { height: compact ? compactRowHeight : rowHeight, compact }
}

/** Whether a chart writes its values over the bars: only bars, and only while they fit. */
export function showsValueLabels(slide: Pick<ChartSlide, "chart" | "series"> & { data: Rows }): boolean {
  return slide.chart === "bar" && slide.data.length * slide.series.length <= contract.limits.barLabels
}
