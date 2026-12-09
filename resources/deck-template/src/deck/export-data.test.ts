import { expect, test } from "vitest"
import { deckExport, downloadName } from "@/deck/export-data"
import fixture from "@/deck/export-fixture.json"
import { CHARTS, LAYOUTS, type ResolvedSlide } from "@/deck/types"

const Custom = () => null

// One slide of every layout. The exporter's own test (.docker/exporter/pptx.test.mjs) builds the
// .pptx from export-fixture.json, so the two sides agree on what the page hands over.
const slides: ResolvedSlide[] = [
  { layout: "cover", title: "Resultado semanal", subtitle: "Lojas físicas", author: "Comercial", date: "09/12/2026", source: 0 },
  { layout: "section", title: "Vendas", number: 1, source: 1 },
  { layout: "bullets", title: "Destaques", bullets: ["Centro bateu a meta", "Sul cresceu"], notes: "Começar pelo Centro", source: 2 },
  {
    layout: "numbers",
    title: "Números da semana",
    kpis: [
      { label: "Venda", value: 850, format: "currency", delta: 0.05, deltaLabel: "vs. semana anterior" },
      { label: "Margem", value: 0.125, format: "percent", delta: -0.015 },
      { label: "Rupturas", value: 12, delta: -0.2, higherIsBetter: false },
      { label: "Lojas", value: 40 },
    ],
    caption: "Fonte: vendas",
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
]

test("a fixture tem todo layout e todo gráfico, para o exportador desenhar cada um", () => {
  expect(new Set(slides.map((slide) => slide.layout))).toEqual(new Set([...LAYOUTS, "error"]))
  expect(new Set(slides.flatMap((slide) => (slide.layout === "chart" ? [slide.chart] : [])))).toEqual(new Set(CHARTS))
})

test("entrega ao exportador o deck da fixture compartilhada com o exportador", () => {
  expect(deckExport({ title: "Resultado semanal", slides: [] }, slides, "Dados de 09/12/2026 10:00")).toEqual(fixture)
})

test("entrega o slide custom sem o componente, e indicadores e células escritos como na tela", () => {
  const [numbers, table, custom] = deckExport({ title: "R", slides: [] }, [slides[3], slides[7], slides[14]], "").slides

  expect(numbers).toMatchObject({ kpis: [{ text: "R$ 850", deltaText: "+5%", good: true }, { text: "12,5%", deltaText: "−1,5%", good: false }, { good: true }, { good: null }] })
  expect(table).toMatchObject({ cells: [["Centro", "R$ 850,50"], ["Sul", ""]] })
  expect(custom).toEqual({ layout: "custom", title: "Mapa", notes: "Falar do mapa" })
})

test("lê o nome do arquivo baixado", () => {
  expect(downloadName("attachment; filename=\"x.pptx\"; filename*=UTF-8''Resultado%20semanal.pptx", "deck.pptx")).toBe("Resultado semanal.pptx")
  expect(downloadName('attachment; filename="resultado.pdf"', "deck.pdf")).toBe("resultado.pdf")
  expect(downloadName(null, "deck.pdf")).toBe("deck.pdf")
})
