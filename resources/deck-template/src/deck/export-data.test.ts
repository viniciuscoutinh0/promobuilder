import { expect, test } from "vitest"
import { deckExport, downloadName } from "@/deck/export-data"
import type { ResolvedSlide } from "@/deck/types"

test("entrega o deck ao exportador como dados, sem o componente dos slides custom", () => {
  const Custom = () => null
  const slides: ResolvedSlide[] = [
    { layout: "cover", title: "Resultado" },
    { layout: "custom", title: "Mapa", component: Custom, notes: "Falar do mapa" },
  ]

  expect(deckExport({ title: "Resultado", slides: [] }, slides, "Dados de 09/12/2026 às 10:00")).toEqual({
    title: "Resultado",
    theme: "claro",
    dataDate: "Dados de 09/12/2026 às 10:00",
    slides: [{ layout: "cover", title: "Resultado" }, { layout: "custom", title: "Mapa", notes: "Falar do mapa" }],
  })
})

test("escreve indicadores e células como na tela", () => {
  const slides: ResolvedSlide[] = [
    { layout: "numbers", title: "Números", kpis: [{ label: "Venda", value: 1_250_000, format: "currency", delta: -0.05, higherIsBetter: true }] },
    { layout: "table", title: "Lojas", columns: [{ key: "loja", label: "Loja" }, { key: "venda", label: "Venda", format: "currency" }], data: [{ loja: "Centro", venda: 850.5 }] },
  ]

  const [numbers, table] = deckExport({ title: "R", slides: [] }, slides, "").slides

  expect(numbers).toMatchObject({ kpis: [{ text: expect.stringMatching(/^R\$\s1,3\smi$/), deltaText: "−5%", good: false }] })
  expect(table).toMatchObject({ cells: [["Centro", expect.stringMatching(/^R\$\s850,50$/)]] })
})

test("lê o nome do arquivo baixado", () => {
  expect(downloadName("attachment; filename=\"x.pptx\"; filename*=UTF-8''Resultado%20semanal.pptx", "deck.pptx")).toBe("Resultado semanal.pptx")
  expect(downloadName('attachment; filename="resultado.pdf"', "deck.pdf")).toBe("resultado.pdf")
  expect(downloadName(null, "deck.pdf")).toBe("deck.pdf")
})
