import { describe, expect, it } from "vitest"
import { formatCell, formatDelta, formatElapsed, formatNumber } from "@/deck/format"

describe("formatting", () => {
  it("writes numbers the Brazilian way", () => {
    expect(formatNumber(1234.56)).toBe("1.234,6")
    expect(formatNumber(0.125, "percent")).toBe("12,5%")
    expect(formatNumber(1500, "currency").replace(/\s/g, " ")).toBe("R$ 1.500")
    expect(formatNumber(87.4, "currency").replace(/\s/g, " ")).toBe("R$ 87,40")
  })

  it("shortens large numbers in headlines", () => {
    expect(formatNumber(48_200_000, "currency", { compact: true }).replace(/\s/g, " ")).toBe("R$ 48,2 mi")
    expect(formatNumber(1_250, "number", { compact: true })).toBe("1.250")
    expect(formatNumber(0, "currency", { compact: true }).replace(/\s/g, " ")).toBe("R$ 0")
  })

  it("signs the changes and leaves empty cells empty", () => {
    expect(formatDelta(0.12)).toBe("+12%")
    expect(formatDelta(-0.035)).toBe("−3,5%")
    expect(formatCell(null)).toBe("")
    expect(formatCell("Loja 1")).toBe("Loja 1")
  })

  it("counts the presentation time", () => {
    expect(formatElapsed(65)).toBe("01:05")
    expect(formatElapsed(3725)).toBe("1:02:05")
  })
})
