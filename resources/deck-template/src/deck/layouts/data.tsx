import { TrendingDown, TrendingUp } from "lucide-react"
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Line, LineChart, Pie, PieChart, XAxis, YAxis } from "recharts"
import { ChartContainer, ChartLegend, ChartLegendContent, type ChartConfig } from "@/components/ui/chart"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { field } from "@/deck/fields"
import { SlideTitle } from "@/deck/frame"
import { formatCell, formatDelta, formatNumber } from "@/deck/format"
import type { ChartSlide, Kpi, NumbersSlide, ResolvedSlide, Rows } from "@/deck/types"
import { cn } from "@/lib/utils"

type Resolved<L extends ResolvedSlide["layout"]> = Extract<ResolvedSlide, { layout: L }>

function Caption({ children, slide }: { children?: string; slide: object }) {
  return children ? <p {...field(slide, "caption")} className="text-lg text-muted-foreground">{children}</p> : null
}

function KpiCard({ kpi, size, slide, path }: { kpi: Kpi; size: string; slide: object; path: string }) {
  const good = kpi.delta === undefined || kpi.delta === 0 ? null : kpi.delta > 0 === (kpi.higherIsBetter ?? true)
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

export function Numbers({ slide }: { slide: Omit<NumbersSlide, "kpis"> & { kpis: Kpi[] } }) {
  // Up to 4 indicators: more than that stops reading as a headline.
  const kpis = slide.kpis.slice(0, 4)
  // The more cards side by side, the smaller the number, so "R$ 48,2 mi" fits a quarter of the slide.
  const size = kpis.length >= 4 ? "text-5xl" : kpis.length === 3 ? "text-6xl" : "text-7xl"
  return (
    <div className="flex flex-1 flex-col gap-12">
      <SlideTitle {...field(slide, "title")}>{slide.title}</SlideTitle>
      <div className={cn("grid gap-6", kpis.length === 4 ? "grid-cols-4" : kpis.length === 3 ? "grid-cols-3" : "grid-cols-2")}>
        {kpis.map((kpi, index) => (
          <KpiCard key={index} kpi={kpi} size={size} slide={slide} path={`kpis.${index}`} />
        ))}
      </div>
      <Caption slide={slide}>{slide.caption}</Caption>
    </div>
  )
}

const color = (index: number) => `var(--chart-${(index % 5) + 1})`

function ChartBody({ slide }: { slide: Omit<ChartSlide, "data"> & { data: Rows } }) {
  const config: ChartConfig = Object.fromEntries(slide.series.map((series, index) => [series.key, { label: series.label, color: color(index) }]))
  const tick = (value: unknown) => (typeof value === "number" ? formatNumber(value, slide.format, { compact: true }) : String(value))
  const axes = [
    <CartesianGrid key="grid" vertical={false} />,
    <XAxis key="x" dataKey={slide.x} tickLine={false} axisLine={false} tickMargin={12} fontSize={16} />,
    <YAxis key="y" tickLine={false} axisLine={false} tickMargin={12} fontSize={16} width={120} tickFormatter={tick} />,
  ]
  const legend = slide.series.length > 1 ? <ChartLegend content={<ChartLegendContent className="text-base" />} /> : null

  if (slide.series.length === 0) {
    return <p className="text-2xl text-muted-foreground">Este gráfico não tem séries.</p>
  }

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
