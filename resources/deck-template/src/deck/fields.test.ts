import { describe, expect, it } from "vitest"
import { fieldMark } from "@/deck/fields"

describe("fieldMark", () => {
  it("marks the path of a text in deck.ts", () => {
    expect(fieldMark(3, "title")).toEqual({ "data-deck-field": "slides.3.title" })
    expect(fieldMark(1, "data.0.loja_nome")).toEqual({ "data-deck-field": "slides.1.data.0.loja_nome" })
    expect(fieldMark(1, "before.bullets.0")).toEqual({ "data-deck-field": "slides.1.before.bullets.0" })
  })

  it("leaves unmarked a path the platform would refuse", () => {
    expect(fieldMark(1, "data.0.Meta 2024")).toEqual({})
    expect(fieldMark(1, "data.0.a-b")).toEqual({})
    expect(fieldMark(1, "a.b.c.d.e.f.g.h")).toEqual({})
  })
})
