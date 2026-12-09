---
name: company-datasets
description: Load before using Promofarma's company data (approved datasets and admin queries through pb.api), or when the person asks for data from the company's systems.
types: [app, deck]
---

# Company data (read-only)

Data from Promofarma's systems is available only through the sources an admin approved for this project; they are listed in your instructions under "Company data". Never invent other dataset or query names, and never write SQL for company data.

- Dataset (table or view): `pb.api.dataset<Row>("name").list({ where, orderBy, order, page, perPage })` returns `{ data, page, perPage, hasMore }`. `where` takes `column: value` or `column: { eq | ne | gt | gte | lt | lte | contains | startsWith: value }` or `column: { in: [values] }`, only on the listed columns.
- Query (admin report): `pb.api.query<Row>("name", { param: value })` returns `{ data }`, typed with the Row listed in your instructions. Dates are "YYYY-MM-DD" strings. Only when a query says "Columns unknown", read its columns from the first rows, and convert decimal values with `Number()` before math or charts: they may arrive as strings.
- Every column may be null: type rows with `| null` and render a dash for empty values.
- Page with `page`/`perPage` and `hasMore`; never load a whole dataset to filter it in the browser.
- In an app, call them through @tanstack/react-query and show loading, empty and error states. In a presentation, call them from the slide loaders in `src/data` (skill `deck-data`); the deck shows loading and errors itself.
- If the person needs data that is not listed, tell them where to request it (see "Company data" in your instructions), then build the screen (or the slide) with example data in src/data until it is approved.
