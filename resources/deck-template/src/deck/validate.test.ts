// The platform's check of src/deck.ts, run with the project's tests on every build. Managed by the
// platform: do not edit. Fix src/deck.ts when it fails.
import { describe, expect, test } from "vitest"
import deck from "@/deck"
import type { Deck } from "@/deck/types"
import contract from "@/deck/contract.json"
import { validateDeck } from "@/deck/validate"

const { slides: MAX_SLIDES, kpis: MAX_KPIS } = contract.limits

const MAX = contract.limits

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

  test("aceita cards, etapas, números em destaque e etiquetas dentro dos limites", () => {
    const problems = validateDeck({
      title: "Resultado",
      slides: [
        { layout: "cards", title: "Pauta", items: [{ title: "Resultados", meta: "20 min" }, { title: "IA" }], current: 2 },
        { layout: "steps", title: "Reforma", steps: [{ value: "37,2%", label: "Margem hoje" }, { value: "40%", label: "Necessária" }] },
        { layout: "stats", title: "Escala", main: { value: "14/12", label: "início" }, items: [{ value: "50", label: "contratados" }] },
        { layout: "tags", title: "Horário", groups: [{ value: "7", heading: "lojas", tags: ["18", "29"] }] },
      ],
    })
    expect(problems).toEqual([])
  })

  test("recusa cards, etapas, números e etiquetas fora dos limites", () => {
    const card = { title: "Item" }
    const step = { value: "1", label: "Um" }
    const problems = validateDeck({
      title: "Resultado",
      slides: [
        { layout: "cards", title: "Pauta", items: [card] },
        { layout: "cards", title: "Pauta", items: [card, { title: " " }], current: 3 },
        { layout: "steps", title: "Etapas", steps: Array(MAX.steps + 1).fill(step) },
        { layout: "steps", title: "Etapas", steps: [step, { value: "", label: "Dois" }] },
        { layout: "stats", title: "Escala", main: { value: "", label: "início" }, items: [] },
        { layout: "tags", title: "Horário", groups: [] },
        { layout: "tags", title: "Horário", groups: [{ heading: "lojas", tags: [] }, { heading: "", tags: Array(MAX.tags + 1).fill("1") }] },
      ],
    })
    expect(problems).toEqual([
      `slide 1 (cards): "items" must have 2 to ${MAX.cards} cards`,
      'slide 2 (cards): every card needs a "title"',
      'slide 2 (cards): "current" must be the number of a card, from 1 to 2',
      `slide 3 (steps): "steps" must have 2 to ${MAX.steps} steps`,
      'slide 4 (steps): every step needs a "value" and a "label"',
      'slide 5 (stats): "main" needs a "value" and a "label"',
      `slide 5 (stats): "items" must have 1 to ${MAX.stats} numbers`,
      `slide 6 (tags): "groups" must have 1 to ${MAX.tagGroups} groups`,
      'slide 7 (tags): every group needs a "heading"',
      `slide 7 (tags): every group needs 1 to ${MAX.tags} tags, none empty`,
    ])
  })

  test("recusa um fundo que não existe", () => {
    expect(validateDeck({ title: "R", slides: [{ ...closing, tone: "azul" as never }] })).toEqual(['slide 1 (closing): tone "azul" does not exist; use one of claro, escuro, vermelho'])
  })
})
