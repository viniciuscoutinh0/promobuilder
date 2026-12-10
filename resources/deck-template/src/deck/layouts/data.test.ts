import { expect, it } from "vitest"
import contract from "@/deck/contract.json"
import { KPI_GRID } from "@/deck/layouts/data"

it("lays out every number of indicators a slide may show", () => {
  expect(Object.keys(KPI_GRID).map(Number)).toEqual(Array.from({ length: contract.limits.kpis }, (_, index) => index + 1))
})
