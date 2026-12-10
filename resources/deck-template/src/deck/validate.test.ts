// The platform's check of src/deck.ts, run with the project's tests on every build. Managed by the
// platform: do not edit. Fix src/deck.ts when it fails.
import { describe, expect, test } from "vitest"
import deck from "@/deck"
import type { Deck } from "@/deck/types"
import { MAX_KPIS, MAX_SLIDES, validateDeck } from "@/deck/validate"

test("src/deck.ts segue as regras da plataforma", () => {
  const problems = validateDeck(deck)
  if (problems.length > 0) throw new Error(`src/deck.ts breaks the platform's rules:\n- ${problems.join("\n- ")}`)
})

describe("validateDeck", () => {
  const closing = { layout: "closing" as const, title: "Obrigado" }

  test("aceita um deck dentro das regras", () => {
    expect(validateDeck({ title: "Resultado", slides: [closing] })).toEqual([])
  })

  test("recusa mais slides que o limite e textos vazios", () => {
    const deck: Deck = { title: "Resultado", slides: Array.from({ length: MAX_SLIDES + 1 }, () => closing) }
    expect(validateDeck(deck)).toEqual([`the deck has ${MAX_SLIDES + 1} slides; the limit is ${MAX_SLIDES}`])
    expect(validateDeck({ title: " ", slides: [{ layout: "bullets", title: "", bullets: [] }] })).toEqual([
      'the deck "title" is empty',
      'slide 1 (bullets): "title" is empty',
      'slide 1 (bullets): "bullets" is empty',
    ])
  })

  test("recusa gráfico sem série e indicadores demais", () => {
    const kpi = { label: "Vendas", value: 1 }
    const problems = validateDeck({
      title: "Resultado",
      slides: [
        { layout: "chart", title: "Vendas", chart: "bar", x: "loja", series: [], data: [] },
        { layout: "numbers", title: "Números", kpis: Array(MAX_KPIS + 1).fill(kpi) },
      ],
    })
    expect(problems).toEqual(['slide 1 (chart): "series" needs at least one series', `slide 2 (numbers): "kpis" must have 1 to ${MAX_KPIS} indicators`])
  })
})
