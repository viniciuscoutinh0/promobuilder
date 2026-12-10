import { expect, it } from "vitest"
import contract from "@/deck/contract.json"
import type { ResolvedSlide } from "@/deck/types"
import { isHero, pageTitle, statsPerRow, kpiLayout, ordinal, sealWordmark, showsValueLabels, stepRole, tableRows } from "@/deck/look"

it("draws the cover and closing as hero slides", () => {
  expect((["cover", "section", "numbers", "closing"] as ResolvedSlide["layout"][]).map((layout) => isHero(layout))).toEqual([true, false, false, true])
})

it("puts the red logo on a red slide's white seal, the white logo elsewhere", () => {
  expect([sealWordmark("vermelho"), sealWordmark("claro"), sealWordmark("escuro")]).toEqual(["red", "white", "white"])
})

it("puts two stats per row from three on", () => {
  expect([1, 2, 3, 4].map(statsPerRow)).toEqual([1, 1, 2, 2])
})

it("writes the page in a continued table's title", () => {
  expect(pageTitle({ title: "Lojas" })).toBe("Lojas")
  expect(pageTitle({ title: "Lojas", page: { index: 2, count: 3 } })).toBe("Lojas (2/3)")
})

it("numbers cards and sections with two digits", () => {
  expect([1, 9, 12].map(ordinal)).toEqual(["01", "09", "12"])
})

it("lays out every number of indicators a slide may show, one alone on half the row", () => {
  const layouts = Array.from({ length: contract.limits.kpis }, (_, index) => kpiLayout(index + 1))
  expect(layouts.map((layout) => layout.perRow)).toEqual([2, 2, 3, 4])
  expect(layouts.every((layout, index) => index === 0 || layout.valueSize <= layouts[index - 1].valueSize)).toBe(true)
})

it("starts a chain of steps plain, marks the steps between and highlights the result", () => {
  expect([0, 1, 2, 3].map((index) => stepRole(index, 4))).toEqual(["start", "step", "step", "result"])
  expect([0, 1].map((index) => stepRole(index, 2))).toEqual(["start", "result"])
})

it("makes the rows of a long table page shorter, so the page fits above the footer", () => {
  expect(tableRows(contract.table.compactFrom - 1)).toEqual({ height: contract.table.rowHeight, compact: false })
  expect(tableRows(contract.limits.tableRows)).toEqual({ height: contract.table.compactRowHeight, compact: true })
})

it("writes values over the bars only while they fit", () => {
  const series = [{ key: "a", label: "A" }]
  const rows = (count: number) => Array.from({ length: count }, () => ({ a: 1 }))
  expect(showsValueLabels({ chart: "bar", series, data: rows(contract.limits.barLabels) })).toBe(true)
  expect(showsValueLabels({ chart: "bar", series, data: rows(contract.limits.barLabels + 1) })).toBe(false)
  expect(showsValueLabels({ chart: "line", series, data: rows(2) })).toBe(false)
})
