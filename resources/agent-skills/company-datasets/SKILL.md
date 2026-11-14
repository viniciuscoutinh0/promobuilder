---
name: company-datasets
description: Load before using Promofarma's company data (approved datasets and admin queries through pb.api), or when the person asks for data from the company's systems.
---

# Company data (read-only)

Data from Promofarma's systems is available only through the sources an admin approved for this project; they are listed in your instructions under "Company data". Never invent other dataset or query names, and never write SQL for company data.

- Dataset (table or view): `pb.api.dataset<Row>("name").list({ where, orderBy, order, page, perPage })` returns `{ data, page, perPage, hasMore }`. `where` takes `column: value` or `column: { eq | ne | gt | gte | lt | lte | contains | startsWith: value }` or `column: { in: [values] }`, only on the listed columns.
- Query (admin report): `pb.api.query<Row>("name", { param: value })` returns `{ data }`. Dates are "YYYY-MM-DD" strings. Decimal columns in query results may arrive as strings: convert with `Number()` before math or charts. Its columns come from its SQL: read them from the first rows.
- Every column may be null: type rows with `| null` and render a dash for empty values.
- Page with `page`/`perPage` and `hasMore`; never load a whole dataset to filter it in the browser.
- Call them through @tanstack/react-query and show loading, empty and error states.
- If the person needs data that is not listed, tell them to request it in the project's "Dados" tab, then build the screen with mock data in src/data until it is approved.
