import { expect, test } from "vitest"
import { downloadName } from "@/deck/download"

test("lê o nome do arquivo baixado", () => {
  expect(downloadName("attachment; filename=\"x.pptx\"; filename*=UTF-8''Resultado%20semanal.pptx", "deck.pptx")).toBe("Resultado semanal.pptx")
  expect(downloadName('attachment; filename="resultado.pdf"', "deck.pdf")).toBe("resultado.pdf")
  expect(downloadName(null, "deck.pdf")).toBe("deck.pdf")
})
