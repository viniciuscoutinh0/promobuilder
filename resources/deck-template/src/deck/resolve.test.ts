import { describe, expect, it } from "vitest"
import { MAX_TABLE_ROWS, resolveSlides } from "@/deck/resolve"
import type { Slide } from "@/deck/types"

const rows = (count: number) => Array.from({ length: count }, (_, index) => ({ loja: `Loja ${index + 1}` }))

describe("resolveSlides", () => {
  it("loads the data of every slide", async () => {
    const slides: Slide[] = [{ layout: "chart", title: "Vendas", chart: "bar", x: "loja", series: [{ key: "vendas", label: "Vendas" }], data: async () => [{ loja: "Loja 1", vendas: 10 }] }]

    const [chart] = await resolveSlides(slides)

    expect(chart).toMatchObject({ layout: "chart", data: [{ loja: "Loja 1", vendas: 10 }] })
  })

  it("continues a long table on the next slides, numbering the pages", async () => {
    const slides: Slide[] = [{ layout: "table", title: "Lojas", columns: [{ key: "loja", label: "Loja" }], data: rows(MAX_TABLE_ROWS * 2 + 1) }]

    const pages = await resolveSlides(slides)

    expect(pages).toHaveLength(3)
    expect(pages.map((page) => (page.layout === "table" ? page.page : null))).toEqual([
      { index: 1, count: 3 },
      { index: 2, count: 3 },
      { index: 3, count: 3 },
    ])
    expect(pages[2].layout === "table" && pages[2].data).toEqual([{ loja: `Loja ${MAX_TABLE_ROWS * 2 + 1}` }])
  })

  it("keeps the position of each slide in deck.slides, also across table pages", async () => {
    const slides = await resolveSlides([
      { layout: "cover", title: "Capa" },
      { layout: "table", title: "Lojas", columns: [{ key: "loja", label: "Loja" }], data: rows(MAX_TABLE_ROWS + 1) },
      { layout: "closing", title: "Fim" },
    ])

    expect(slides.map((slide) => slide.source)).toEqual([0, 1, 1, 2])
    expect(slides[2]).toMatchObject({ firstRow: MAX_TABLE_ROWS })
  })

  it("keeps a short table on one slide", async () => {
    const [table] = await resolveSlides([{ layout: "table", title: "Lojas", columns: [{ key: "loja", label: "Loja" }], data: rows(MAX_TABLE_ROWS) }])

    expect(table.layout === "table" && table.page).toBeUndefined()
  })

  it("shows the failure on its own slide and keeps the others", async () => {
    const slides: Slide[] = [
      { layout: "numbers", title: "Vendas", kpis: async () => Promise.reject(new Error("Consulta fora do ar.")), notes: "Falar da meta." },
      { layout: "closing", title: "Obrigado" },
    ]

    const [failed, closing] = await resolveSlides(slides)

    expect(failed).toMatchObject({ layout: "error", title: "Vendas", notes: "Falar da meta." })
    expect(failed.layout === "error" && failed.message).toContain("Consulta fora do ar.")
    expect(closing.layout).toBe("closing")
  })
})
