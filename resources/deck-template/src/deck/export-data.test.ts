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

test("lê o nome do arquivo baixado", () => {
  expect(downloadName("attachment; filename=\"x.pptx\"; filename*=UTF-8''Resultado%20semanal.pptx", "deck.pptx")).toBe("Resultado semanal.pptx")
  expect(downloadName('attachment; filename="resultado.pdf"', "deck.pdf")).toBe("resultado.pdf")
  expect(downloadName(null, "deck.pdf")).toBe("deck.pdf")
})
