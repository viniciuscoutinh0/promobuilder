import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, LabelList, Line, LineChart, Pie, PieChart, XAxis, YAxis } from "recharts"
import { ChartContainer, ChartLegend, ChartLegendContent, type ChartConfig } from "@/components/ui/chart"
import { field } from "@/deck/fields"
import { ContentSlide } from "@/deck/layouts/text"
import contract from "@/deck/contract.json"
import { columnAlign, formatCell, formatDelta, formatNumber, kpiTone } from "@/deck/format"
import type { Kpi, Resolved, ResolvedSlide } from "@/deck/types"
import { cn } from "@/lib/utils"

type Placed = Pick<ResolvedSlide, "source">

function Caption({ children, slide }: { children?: string; slide: Placed }) {
  return children ? <p {...field(slide, "caption")} className="text-base text-muted-foreground">{children}</p> : null
}

function KpiCard({ kpi, size, slide, path }: { kpi: Kpi; size: string; slide: Placed; path: string }) {
  const good = kpiTone(kpi)
  return (
    <div className="flex min-w-0 flex-col gap-3 rounded-xl bg-card p-6 text-card-foreground">
      <p {...field(slide, `${path}.label`)} className="text-lg font-semibold">{kpi.label}</p>
      <p {...field(slide, `${path}.value`)} className={cn("font-heading font-bold tracking-tight whitespace-nowrap tabular-nums", size, good === false && "text-(--deck-bad)")}>
        {formatNumber(kpi.value, kpi.format, { compact: true })}
      </p>
      {(kpi.delta !== undefined || kpi.note) && (
        <div className="flex flex-col gap-1 text-base text-muted-foreground">
          {kpi.delta !== undefined && (
            <p>
              <span className={cn("font-bold tabular-nums", good === true && "text-(--deck-good)", good === false && "text-(--deck-bad)", good === null && "text-card-foreground")}>
                {formatDelta(kpi.delta)}
              </span>
              {kpi.deltaLabel && <span {...field(slide, `${path}.deltaLabel`)}> {kpi.deltaLabel}</span>}
            </p>
          )}
          {kpi.note && <p {...field(slide, `${path}.note`)}>{kpi.note}</p>}
        </div>
      )}
    </div>
  )
}

// By how many cards sit side by side, up to the contract's limit: the more cards, the smaller the
// number, so "R$ 48,2 mi" fits a quarter of the slide.
export const KPI_GRID: Record<number, { columns: string; size: string }> = {
  1: { columns: "grid-cols-2", size: "text-6xl" },
  2: { columns: "grid-cols-2", size: "text-6xl" },
  3: { columns: "grid-cols-3", size: "text-5xl" },
  4: { columns: "grid-cols-4", size: "text-[40px]" },
}

export function Numbers({ slide }: { slide: Resolved<"numbers"> }) {
  const { kpis } = slide
  const { columns, size } = KPI_GRID[Math.max(kpis.length, 1)]
  return (
    <ContentSlide slide={slide} title={slide.title}>
      <div className={cn("grid gap-4", columns)}>
        {kpis.map((kpi, index) => (
          <KpiCard key={index} kpi={kpi} size={size} slide={slide} path={`kpis.${index}`} />
        ))}
      </div>
      <Caption slide={slide}>{slide.caption}</Caption>
    </ContentSlide>
  )
}

// The design system's chart colors, --chart-1 to --chart-N, repeated past the last one.
const color = (index: number) => `var(--chart-${(index % contract.limits.chartColors) + 1})`

function ChartBody({ slide }: { slide: Resolved<"chart"> }) {
  const config: ChartConfig = Object.fromEntries(slide.series.map((series, index) => [series.key, { label: series.label, color: color(index) }]))
  const tick = (value: unknown) => (typeof value === "number" ? formatNumber(value, slide.format, { compact: true }) : String(value))
  const axes = [
    <CartesianGrid key="grid" vertical={false} />,
    <XAxis key="x" dataKey={slide.x} tickLine={false} axisLine={false} tickMargin={12} fontSize={16} />,
    <YAxis key="y" tickLine={false} axisLine={false} tickMargin={12} fontSize={16} width={120} tickFormatter={tick} />,
  ]
  // Values over the bars, as long as they fit.
  const labeled = slide.data.length * slide.series.length <= contract.limits.barLabels
  const legend = slide.series.length > 1 ? <ChartLegend content={<ChartLegendContent className="text-base" />} /> : null

  if (slide.chart === "pie" || slide.chart === "donut") {
    const series = slide.series[0]
    return (
      <ChartContainer config={config} className="aspect-auto size-full">
        <PieChart accessibilityLayer>
          <Pie
            data={slide.data}
            dataKey={series.key}
            nameKey={slide.x}
            innerRadius={slide.chart === "donut" ? "55%" : 0}
            outerRadius="85%"
            isAnimationActive={false}
            label={({ name, value }) => `${name}: ${tick(value)}`}
            fontSize={16}
          >
            {slide.data.map((_, index) => (
              <Cell key={index} fill={color(index)} />
            ))}
          </Pie>
        </PieChart>
      </ChartContainer>
    )
  }

  if (slide.chart === "line") {
    return (
      <ChartContainer config={config} className="aspect-auto size-full">
        <LineChart data={slide.data} accessibilityLayer>
          {axes}
          {legend}
          {slide.series.map((series, index) => (
            <Line key={series.key} dataKey={series.key} name={series.label} stroke={color(index)} strokeWidth={3} dot={false} isAnimationActive={false} />
          ))}
        </LineChart>
      </ChartContainer>
    )
  }

  if (slide.chart === "area") {
    return (
      <ChartContainer config={config} className="aspect-auto size-full">
        <AreaChart data={slide.data} accessibilityLayer>
          {axes}
          {legend}
          {slide.series.map((series, index) => (
            <Area key={series.key} dataKey={series.key} name={series.label} stroke={color(index)} fill={color(index)} fillOpacity={0.2} strokeWidth={3} isAnimationActive={false} />
          ))}
        </AreaChart>
      </ChartContainer>
    )
  }

  return (
    <ChartContainer config={config} className="aspect-auto size-full">
      <BarChart data={slide.data} accessibilityLayer margin={labeled ? { top: 24 } : undefined}>
        {axes}
        {legend}
        {slide.series.map((series, index) => (
          <Bar key={series.key} dataKey={series.key} name={series.label} fill={color(index)} radius={[4, 4, 0, 0]} isAnimationActive={false}>
            {labeled && <LabelList dataKey={series.key} position="top" offset={6} fontSize={13} className="fill-foreground" formatter={tick} />}
          </Bar>
        ))}
      </BarChart>
    </ChartContainer>
  )
}

export function Chart({ slide }: { slide: Resolved<"chart"> }) {
  return (
    <ContentSlide slide={slide} title={slide.title} className="gap-5">
      <div className="min-h-0 flex-1">
        <ChartBody slide={slide} />
      </div>
      <Caption slide={slide}>{slide.caption}</Caption>
    </ContentSlide>
  )
}

export function DataTable({ slide }: { slide: Resolved<"table"> }) {
  const align = (column: (typeof slide.columns)[number]) => (columnAlign(column) === "right" ? "text-right" : "text-left")
  const title = slide.page ? `${slide.title} (${slide.page.index}/${slide.page.count})` : slide.title
  // Shorter rows and smaller text on a long page, so it fits above the footer (the exporter does the same).
  const { rowHeight, compactRowHeight, compactFrom } = contract.table
  const compact = slide.data.length >= compactFrom
  return (
    <ContentSlide slide={slide} title={title} className="gap-5">
      <table className={cn("w-full border-separate", compact ? "border-spacing-y-0.5 text-[15px]" : "border-spacing-y-1 text-lg")}>
        <thead>
          <tr>
            {slide.columns.map((column, index) => (
              <th key={column.key} {...field(slide, `columns.${index}.label`)} className={cn("px-5 pb-1 text-base font-semibold", align(column))}>
                {column.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {slide.data.map((row, index) => (
            <tr key={index} className="bg-card text-card-foreground" style={{ height: compact ? compactRowHeight : rowHeight }}>
              {slide.columns.map((column, columnIndex) => (
                <td
                  key={column.key}
                  {...field(slide, `data.${(slide.firstRow ?? 0) + index}.${column.key}`)}
                  className={cn("px-5 py-0 tabular-nums first:rounded-s-lg first:font-semibold last:rounded-e-lg", align(column), columnIndex > 0 && "font-medium")}
                >
                  {formatCell(row[column.key], column.format)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      <Caption slide={slide}>{slide.caption}</Caption>
    </ContentSlide>
  )
}
