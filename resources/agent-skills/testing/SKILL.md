---
name: testing
description: Load before writing or changing logic, data handling, hooks, zod schemas, calculations or business rules (test first), and whenever run_checks reports a failing test.
types: [app, deck]
---

# Test first

Logic, data, hooks, schemas and business rules are written test first. A change that is only visual or only text needs no test.

## The loop
1. Write the test of the behavior the person asked for, next to the code: `src/lib/price.ts` → `src/lib/price.test.ts`, `src/components/OrderForm.tsx` → `src/components/OrderForm.test.tsx`.
2. Call `run_checks` and see the new test fail for the right reason (a missing function or a wrong value, not a typo in the test).
3. Write the smallest code that makes it pass; call `run_checks` until every step passes (typecheck, tests, lint).
4. Before you finish any change that touched code, `run_checks` must pass. Never leave a failing test behind: the build runs the same checks, and a failing test or a lint error fails it.

## What to test
- Pure functions first: extract calculations, formatting, filters and validations from components into `src/lib/*.ts` and test them with plain inputs and outputs. Cover the edge cases the person cares about (zero, empty, negative, dates at the end of the month).
- Components: what a person sees and does, never implementation details. Query by role and label (`getByRole("button", { name: "Salvar" })`, `getByLabelText("Quantidade")`), act with `@testing-library/user-event`, assert what appears.
- One behavior per test, named in pt-BR after it: `test("soma o total dos itens em centavos", ...)`.

## Tools
```ts
import { describe, expect, test, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { installFakePb } from "@/lib/promobuilder-fake";
```
- `installFakePb({ user, tables, queries, datasets, companyQueries })` replaces the platform API with an in-memory one, so components use the real SDK. `tables` are the app's rows, `queries` and `companyQueries` map a name to rows or to `(params) => rows`. It returns `backend.rows("table")` to assert what was saved, `backend.calls`, and `backend.failNext(path, status, message)` to test error states. It is reset after each test.
- Components using react-query need a provider: wrap with `<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>`.
- Wait for data with `findBy...`; never use timers or `setTimeout` to wait.
- Matchers like `toBeInTheDocument()` and `toHaveValue()` are available.

## Never cheat
Never delete a test, skip it (`.skip`, `.todo`), focus it (`.only`), or weaken or remove an assertion to make the checks pass, unless the person asked for a different behavior: then change the test first to describe the new behavior. When a build fails on a test, fix the code, not the test. The platform reports every deleted test, skip and removed assertion. Never edit `src/lib/promobuilder-fake.ts`, `src/vitest-env.d.ts` or any test config.
