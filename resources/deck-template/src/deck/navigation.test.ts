import { describe, expect, it } from "vitest"
import { hashOf, keyAction, ownsInput, slideFromHash } from "@/deck/navigation"

describe("slideFromHash", () => {
  it("reads the slide number of the address", () => {
    expect(slideFromHash("#/3", 10)).toBe(2)
    expect(hashOf(2)).toBe("#/3")
  })

  it("starts at the first slide without a number, and stays inside the deck", () => {
    expect(slideFromHash("", 10)).toBe(0)
    expect(slideFromHash("#/0", 10)).toBe(0)
    expect(slideFromHash("#/99", 10)).toBe(9)
  })
})

describe("keyAction", () => {
  it("moves with the arrows, the clicker keys and space", () => {
    expect(["ArrowRight", "PageDown", " "].map(keyAction)).toEqual(["next", "next", "next"])
    expect(["ArrowLeft", "PageUp"].map(keyAction)).toEqual(["previous", "previous"])
    expect(keyAction("x")).toBeNull()
  })
})

describe("ownsInput", () => {
  it("leaves every key to text fields and only activation keys to links and marked controls", () => {
    document.body.innerHTML = '<input id="field"><div data-own-keys><button id="inner">ok</button></div><button id="deck">x</button>'
    const field = document.getElementById("field")
    const inner = document.getElementById("inner")
    const deck = document.getElementById("deck")

    expect(ownsInput(field, "ArrowRight")).toBe(true)
    expect(ownsInput(inner, " ")).toBe(true)
    expect(ownsInput(inner, "ArrowRight")).toBe(false)
    expect(ownsInput(inner)).toBe(true)
    expect(ownsInput(deck, " ")).toBe(false)
  })
})
