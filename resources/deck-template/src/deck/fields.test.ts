import { describe, expect, it } from "vitest"
import { field } from "@/deck/fields"
import { resolveSlides, MAX_TABLE_ROWS } from "@/deck/resolve"

describe("field", () => {
  it("marks the path of a text in deck.ts only when Visual Edits are on", () => {
    expect(field({ source: 3 }, "title", true)).toEqual({ "data-deck-field": "slides.3.title" })
    expect(field({ source: 3 }, "title", false)).toEqual({})
    expect(field({}, "title", true)).toEqual({})
    expect(field({ source: 1 }, "data.0.loja_nome", true)).toEqual({ "data-deck-field": "slides.1.data.0.loja_nome" })
    expect(field({ source: 1 }, "data.0.Meta 2024", true)).toEqual({})
    expect(field({ source: 1 }, "data.0.a.b", true)).toEqual({ "data-deck-field": "slides.1.data.0.a.b" })
  })

  it("keeps the position of each slide in deck.slides, also across table pages", async () => {
    const rows = Array.from({ length: MAX_TABLE_ROWS + 1 }, (_, index) => ({ loja: `Loja ${index}` }))
    const slides = await resolveSlides([
      { layout: "cover", title: "Capa" },
      { layout: "table", title: "Lojas", columns: [{ key: "loja", label: "Loja" }], data: rows },
      { layout: "closing", title: "Fim" },
    ])

    expect(slides.map((slide) => slide.source)).toEqual([0, 1, 1, 2])
    expect(slides[2]).toMatchObject({ firstRow: MAX_TABLE_ROWS })
  })
})
