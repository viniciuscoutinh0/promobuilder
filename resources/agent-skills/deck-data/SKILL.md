---
name: deck-data
description: Load before putting data on slides (indicators, charts, tables) from the company's data, from the app the presentation was made from or from an uploaded spreadsheet, or before writing the loaders in src/data and their tests.
types: [deck]
---

# Data on slides

A presentation only reads data. It has no forms, no per-user tables and sends no emails.

## Where a slide gets its data
The `kpis` of a `numbers` slide and the `data` of `chart` and `table` slides take fixed values or a loader: an `async` function returning the rows. Put loaders in `src/data/<subject>.ts`, never inline in `src/deck.ts`:

```ts
import { pb } from "@/lib/promobuilder";
import type { Kpi, Rows } from "@/deck/types";

type VendaSemana = { semana: string; vendas: number | null; meta: number | null };

export async function vendasPorSemana(): Promise<Rows> {
  const { data } = await pb.api.query<VendaSemana>("vendas_por_semana", { mes: "2026-11" });
  return data.map((row) => ({ semana: row.semana, vendas: Number(row.vendas ?? 0), meta: Number(row.meta ?? 0) }));
}

export async function indicadoresDoMes(): Promise<Kpi[]> {
  const rows = await vendasPorSemana();
  const total = rows.reduce((sum, row) => sum + Number(row.vendas), 0);
  return [{ label: "Faturamento", value: total, format: "currency" }];
}
```
- Company data (load `company-datasets`): `pb.api.query` and `pb.api.dataset`, only the sources approved for the project. The build fails a deck that names a source the project may not use.
- The app the presentation was made from (listed in your brief under "Data of the app"): `pb.sourceApp.query<Row>("<query>", params)` runs one of the app's db/queries, and `pb.sourceApp.table<Row>("<table>").list(...)` / `.get(id)` read its tables, with the same options as `pb.db.table`. Only what the app published, read-only. Each person sees what the app shows them: a per-user table gives only that person's rows, and someone who cannot open the app gets a 403 error on the slide. Prefer the app's queries for totals; use only the names listed in the brief. The brief shows each query's published SQL: read its columns, units and the rows it counts there, and type the row after it.
- An uploaded spreadsheet: create a read-only table with its own migration (`db/migrations/001_create_<name>.sql`, a `STRICT` table with `id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT` plus its columns), declare it in `app.config.json` as `{"tables": {"<name>": {"access": "read-only"}}}`, then call `import_spreadsheet` to fill it. Read it with `pb.db.table<Row>("<name>").list({ perPage: 1000 })`, or total it with a query in `db/queries/<name>.sql` (one SELECT with named parameters) and `pb.db.query<Row>("<name>", params)`.
- Every value may be null: convert with `Number(value ?? 0)` before sums and charts.
- Keep the rows a slide needs: aggregate in the query or the loader (totals per store, the top 10), never send thousands of rows to a chart.
- Values stay numbers in the rows; the layouts format them (`format: "currency" | "percent" | "number"`). Percentages are fractions (0.125 is 12,5%).
- While a source is not approved yet, use fixed example values in the loader, tell the person, and record it in SPEC.md under Dados.
- Never make a loader throw on purpose to report a doubt about the data (units, scope, missing fields): the slide would show it as an error to everyone who watches. Use the data that exists, say on the slide what it counts (caption, label), and put the doubt in your answer to the person.

## Tests
Loaders are logic: write their tests first (load `testing`). Replace the platform with `installFakePb({ companyQueries: { vendas_por_semana: [...] }, queries: {...}, tables: {...}, sourceQueries: {...}, sourceTables: {...} })` and assert the rows or indicators a loader returns: totals, variations, the null cases and the top N.

A loader that fails shows the error on its own slide; the other slides keep working.
