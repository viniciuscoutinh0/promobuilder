import { expect, test } from "vitest"
import { deckExport } from "@/deck/export-data"
import fixture from "@/deck/export-fixture.json"
import contract from "@/deck/contract.json"
import { CHARTS, LAYOUTS, TONES, type ResolvedSlide } from "@/deck/types"

const Custom = () => null

// One slide of every layout. The exporter's own test (.docker/exporter/pptx.test.mjs) builds the
// .pptx from export-fixture.json, so the two sides agree on what the page hands over.
type Untoned = ResolvedSlide extends infer S ? (S extends unknown ? Omit<S, "tone"> & { tone?: ResolvedSlide["tone"] } : never) : never

const slides = ([
  { layout: "cover", title: "Resultado semanal", subtitle: "Lojas físicas", author: "Comercial", date: "09/12/2026", eyebrow: "Comercial · Dezembro", tone: "vermelho", source: 0 },
  { layout: "section", title: "Vendas", number: 1, tag: "Apresentação: Ana", tone: "escuro", source: 1 },
  { layout: "bullets", title: "Destaques", bullets: ["Centro bateu a meta", "Sul cresceu"], notes: "Começar pelo Centro", source: 2 },
  {
    layout: "numbers",
    title: "Números da semana",
    kpis: [
      { label: "Venda", value: 850, format: "currency", delta: 0.05, deltaLabel: "vs. semana anterior", note: "Meta R$ 900 · 94%" },
      { label: "Margem", value: 0.125, format: "percent", delta: -0.015 },
      { label: "Rupturas", value: 12, delta: -0.2, higherIsBetter: false },
      { label: "Lojas", value: 40 },
    ],
    caption: "Fonte: vendas",
    highlight: "Meta do ano: 4%",
    source: 3,
  },
  {
    layout: "chart",
    title: "Venda por dia",
    chart: "bar",
    x: "dia",
    series: [{ key: "venda", label: "Venda" }],
    format: "currency",
    data: [
      { dia: "seg", venda: 10 },
      { dia: "ter", venda: 12 },
    ],
    source: 4,
  },
  {
    layout: "chart",
    title: "Margem por dia",
    chart: "line",
    x: "dia",
    series: [{ key: "margem", label: "Margem" }],
    format: "percent",
    data: [
      { dia: "seg", margem: 0.125 },
      { dia: "ter", margem: 0.13 },
    ],
    source: 5,
  },
  {
    layout: "chart",
    title: "Por canal",
    chart: "donut",
    x: "canal",
    series: [{ key: "pedidos", label: "Pedidos" }],
    data: [
      { canal: "App", pedidos: 3 },
      { canal: "Site", pedidos: 5 },
    ],
    source: 6,
  },
  {
    layout: "table",
    title: "Lojas",
    columns: [
      { key: "loja", label: "Loja" },
      { key: "venda", label: "Venda", format: "currency" },
    ],
    data: [
      { loja: "Centro", venda: 850.5 },
      { loja: "Sul", venda: null },
    ],
    page: { index: 1, count: 2 },
    source: 7,
  },
  { layout: "two-columns", title: "Antes e depois", left: { heading: "Hoje", bullets: ["Manual"] }, right: { heading: "Amanhã", value: "R$ 1,2 mi", text: "Automático" }, source: 8 },
  { layout: "comparison", title: "Processo", before: { heading: "Antes", text: "Três dias" }, after: { heading: "Depois", text: "Um dia" }, source: 9 },
  { layout: "image", title: "Loja nova", image: "/fotos/loja.jpg", alt: "Fachada", bullets: ["Aberta em dezembro"], imageSide: "right", source: 10 },
  { layout: "quote", quote: "Vendemos mais.", author: "Ana", role: "Gerente", source: 11 },
  { layout: "closing", title: "Obrigado", contact: "comercial@promofarma.com.br", source: 12 },
  { layout: "error", title: "Estoque", message: "Os dados não carregaram.", source: 13 },
  { layout: "custom", title: "Mapa", component: Custom, notes: "Falar do mapa", source: 14 },
  { layout: "chart", title: "Por região", chart: "pie", x: "regiao", series: [{ key: "lojas", label: "Lojas" }], data: [{ regiao: "Sul", lojas: 3 }, { regiao: "Norte", lojas: 2 }], source: 15 },
  { layout: "chart", title: "Estoque", chart: "area", x: "dia", series: [{ key: "itens", label: "Itens" }], data: [{ dia: "seg", itens: 120 }, { dia: "ter", itens: 90 }], source: 16 },
  {
    layout: "cards",
    title: "Pauta",
    text: "O que vamos ver hoje",
    items: [
      { title: "Resultados", text: "Venda e margem", meta: "20 min" },
      { title: "IA na prática", meta: "40 min" },
    ],
    current: 2,
    source: 17,
  },
  {
    layout: "steps",
    title: "Reforma tributária",
    steps: [
      { value: "37,2%", label: "Margem hoje", text: "novembro" },
      { value: "≈ +5%", label: "Efeito nos preços" },
    ],
    highlight: "Em andamento: preços por canal",
    source: 18,
  },
  { layout: "stats", title: "Escala 5x2", main: { value: "14/12", label: "início da nova escala" }, items: [{ value: "50", label: "contratados" }, { value: "+4%", label: "no quadro" }], tone: "escuro", source: 19 },
  { layout: "tags", title: "Horário das lojas", groups: [{ value: "7", heading: "lojas", text: "das 6h às 24h", label: "Lojas", tags: ["18", "29"] }], source: 20 },
] as Untoned[]).map((slide) => ({ tone: "claro", ...slide }) as ResolvedSlide)

test("a fixture tem todo layout e todo gráfico, para o exportador desenhar cada um", () => {
  expect(new Set(slides.map((slide) => slide.layout))).toEqual(new Set([...LAYOUTS, "error"]))
  expect(new Set(slides.flatMap((slide) => (slide.layout === "chart" ? [slide.chart] : [])))).toEqual(new Set(CHARTS))
})

test("a fixture tem todo fundo", () => {
  expect(new Set(slides.map((slide) => slide.tone))).toEqual(new Set(TONES))
  expect(TONES).toEqual(contract.tones)
})

test("entrega ao exportador o deck da fixture compartilhada com o exportador", () => {
  expect(deckExport({ title: "Resultado semanal", slides: [] }, slides, "Dados de 09/12/2026 10:00")).toEqual(fixture)
})

test("escreve o rodapé com o do deck, ou Promofarma e o título, e a data dos dados", () => {
  expect(deckExport({ title: "Resultado", slides: [] }, [], "Dados de 09/12/2026 10:00").footer).toBe("Promofarma · Resultado · Dados de 09/12/2026 10:00")
  expect(deckExport({ title: "Resultado", footer: "Promofarma · Loja Inteligente", slides: [] }, [], "Dados de hoje").footer).toBe("Promofarma · Loja Inteligente · Dados de hoje")
})

test("entrega o slide custom sem o componente, e indicadores e células escritos como na tela", () => {
  const [numbers, table, custom] = deckExport({ title: "R", slides: [] }, [slides[3], slides[7], slides[14]], "").slides

  expect(numbers).toMatchObject({ kpis: [{ text: "R$ 850", deltaText: "+5%", good: true }, { text: "12,5%", deltaText: "−1,5%", good: false }, { good: true }, { good: null }] })
  expect(table).toMatchObject({ cells: [["Centro", "R$ 850,50"], ["Sul", ""]] })
  expect(custom).toEqual({ layout: "custom", title: "Mapa", notes: "Falar do mapa", tone: "claro", hero: false, wordmark: "white" })
})

test("entrega ao exportador como a página desenha cada slide, para ele não decidir de novo", () => {
  const at = (layout: string) => slides.findIndex((slide) => slide.layout === layout)
  const exported = deckExport({ title: "R", slides: [] }, slides, "").slides

  expect(exported[at("cover")]).toMatchObject({ hero: true })
  expect(exported[at("bullets")]).toMatchObject({ hero: false })
  expect(exported[at("section")]).toMatchObject({ numberText: "01" })
  expect(exported[at("numbers")]).toMatchObject({ perRow: 4, valueSize: 40 })
  expect(exported[at("chart")]).toMatchObject({ valueLabels: true })
  expect(exported[at("table")]).toMatchObject({ rowHeight: 44, compact: false })
  expect(exported[at("cards")]).toMatchObject({ items: [{ number: "01", current: false }, { number: "02", current: true }] })
  expect(exported[at("steps")]).toMatchObject({ steps: [{ role: "start" }, { role: "result" }] })
})
