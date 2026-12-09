import { TrendingDown, TrendingUp } from "lucide-react"
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Line, LineChart, Pie, PieChart, XAxis, YAxis } from "recharts"
import { ChartContainer, ChartLegend, ChartLegendContent, type ChartConfig } from "@/components/ui/chart"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { field } from "@/deck/fields"
import { SlideTitle } from "@/deck/frame"
import contract from "@/deck/contract.json"
import { formatCell, formatDelta, formatNumber, kpiTone } from "@/deck/format"
import type { Kpi, ResolvedSlide } from "@/deck/types"
import { cn } from "@/lib/utils"

type Resolved<L extends ResolvedSlide["layout"]> = Extract<ResolvedSlide, { layout: L }>
type Placed = Pick<ResolvedSlide, "source">

function Caption({ children, slide }: { children?: string; slide: Placed }) {
  return children ? <p {...field(slide, "caption")} className="text-lg text-muted-foreground">{children}</p> : null
}

function KpiCard({ kpi, size, slide, path }: { kpi: Kpi; size: string; slide: Placed; path: string }) {
  const good = kpiTone(kpi)
  const Trend = (kpi.delta ?? 0) < 0 ? TrendingDown : TrendingUp
  return (
    <div className="flex min-w-0 flex-col gap-4 rounded-lg bg-muted p-8">
      <p {...field(slide, `${path}.label`)} className="text-xl text-muted-foreground">{kpi.label}</p>
      <p {...field(slide, `${path}.value`)} className={cn("font-heading font-semibold tracking-tight whitespace-nowrap tabular-nums", size)}>{formatNumber(kpi.value, kpi.format, { compact: true })}</p>
      {kpi.delta !== undefined && (
        <p className={cn("flex items-center gap-2 text-xl font-medium", good === true && "text-pf-green-strong", good === false && "text-pf-danger-texto")}>
          <Trend className="size-6" aria-hidden="true" />
          <span className="tabular-nums">{formatDelta(kpi.delta)}</span>
          {kpi.deltaLabel && <span {...field(slide, `${path}.deltaLabel`)} className="font-normal text-muted-foreground">{kpi.deltaLabel}</span>}
        </p>
      )}
    </div>
  )
}

// By how many cards sit side by side, up to the contract's limit: the more cards, the smaller the
// number, so "R$ 48,2 mi" fits a quarter of the slide.
export const KPI_GRID: Record<number, { columns: string; size: string }> = {
  1: { columns: "grid-cols-2", size: "text-7xl" },
  2: { columns: "grid-cols-2", size: "text-7xl" },
  3: { columns: "grid-cols-3", size: "text-6xl" },
  4: { columns: "grid-cols-4", size: "text-5xl" },
}

export function Numbers({ slide }: { slide: Resolved<"numbers"> }) {
  const { kpis } = slide
  const { columns, size } = KPI_GRID[Math.max(kpis.length, 1)]
  return (
    <div className="flex flex-1 flex-col gap-12">
      <SlideTitle {...field(slide, "title")}>{slide.title}</SlideTitle>
      <div className={cn("grid gap-6", columns)}>
        {kpis.map((kpi, index) => (
          <KpiCard key={index} kpi={kpi} size={size} slide={slide} path={`kpis.${index}`} />
        ))}
      </div>
      <Caption slide={slide}>{slide.caption}</Caption>
    </div>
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
      <BarChart data={slide.data} accessibilityLayer>
        {axes}
        {legend}
        {slide.series.map((series, index) => (
          <Bar key={series.key} dataKey={series.key} name={series.label} fill={color(index)} radius={[4, 4, 0, 0]} isAnimationActive={false} />
        ))}
      </BarChart>
    </ChartContainer>
  )
}

export function Chart({ slide }: { slide: Resolved<"chart"> }) {
  return (
    <div className="flex flex-1 flex-col gap-8">
      <SlideTitle {...field(slide, "title")}>{slide.title}</SlideTitle>
      <div className="min-h-0 flex-1">
        <ChartBody slide={slide} />
      </div>
      <Caption slide={slide}>{slide.caption}</Caption>
    </div>
  )
}

export function DataTable({ slide }: { slide: Resolved<"table"> }) {
  const align = (column: (typeof slide.columns)[number]) => (column.align ?? (column.format ? "right" : "left")) === "right" ? "text-right" : "text-left"
  return (
    <div className="flex flex-1 flex-col gap-8">
      <SlideTitle>
        <span {...field(slide, "title")}>{slide.title}</span>
        {slide.page && <span className="ms-4 text-3xl font-normal text-muted-foreground tabular-nums">{slide.page.index}/{slide.page.count}</span>}
      </SlideTitle>
      <div className="overflow-hidden rounded-lg ring-1 ring-foreground/10">
        <Table className="text-lg">
          <TableHeader className="bg-muted">
            <TableRow>
              {slide.columns.map((column, index) => (
                <TableHead key={column.key} {...field(slide, `columns.${index}.label`)} className={cn("h-11 px-5 text-base text-muted-foreground", align(column))}>
                  {column.label}
                </TableHead>
              ))}
            </TableRow>
          </TableHeader>
          <TableBody>
            {slide.data.map((row, index) => (
              <TableRow key={index}>
                {slide.columns.map((column) => (
                  <TableCell key={column.key} {...field(slide, `data.${(slide.firstRow ?? 0) + index}.${column.key}`)} className={cn("px-5 py-2.5", align(column))}>
                    {formatCell(row[column.key], column.format)}
                  </TableCell>
                ))}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
      <Caption slide={slide}>{slide.caption}</Caption>
    </div>
  )
}
