---
name: sqlite-data
description: Load before creating or changing tables, migrations, app.config.json, db/queries or any code that reads or writes the app's own database (pb.db).
---

# App database (SQLite)

Data that must persist (shared between sessions or users) lives in the app's own SQLite database. Never store it in localStorage.

## Migrations
Create and change tables only with migration files; the platform applies them (preview on every build, production when the app is published) and fails the build with the reason if something is wrong.
- Files: `db/migrations/NNN_description.sql` (e.g. `001_create_tasks.sql`), applied once in name order. Never edit or delete a migration that already exists: create the next number.
- Allowed statements: `CREATE TABLE ... STRICT`, `ALTER TABLE ... ADD COLUMN`, `CREATE [UNIQUE] INDEX`, `DROP INDEX`, `INSERT ... VALUES` (seed rows; no INSERT ... SELECT or OR REPLACE), and, only when the person asks to remove data, `ALTER TABLE ... DROP COLUMN` or `DROP TABLE`. No PRAGMA, ATTACH, triggers or views.
- Every table is `STRICT` and has these columns, filled by the platform: `id INTEGER PRIMARY KEY, owner_id INTEGER, created_at TEXT, updated_at TEXT`.
- Names are lowercase snake_case and never start with "_". Types: INTEGER, REAL, TEXT or ANY (no BLOB).
- Booleans are INTEGER 0/1, dates TEXT "YYYY-MM-DD" or ISO 8601, money INTEGER cents, lists and objects TEXT (JSON).
- Relations: `customer_id INTEGER REFERENCES customers(id)`. Add indexes for columns used in filters and ordering.

Example:
```sql
CREATE TABLE products (
    id INTEGER PRIMARY KEY,
    owner_id INTEGER,
    created_at TEXT,
    updated_at TEXT,
    name TEXT NOT NULL,
    ean TEXT,
    price_cents INTEGER NOT NULL DEFAULT 0
) STRICT;
CREATE INDEX products_name ON products (name);
```

## Access rules: app.config.json
Declare every table the app uses in app.config.json at the project root, with its access rule, or the platform rejects the calls:
`{"tables": {"tasks": {"access": "per-user"}, "categories": {"access": "shared"}, "states": {"access": "read-only"}}}`
- "per-user": each user only sees the rows they created.
- "shared": every user of the app reads and writes all rows.
- "read-only": the app only reads; rows come from INSERTs in migrations.

## Table API
`import { pb } from "@/lib/promobuilder";` then `pb.db.table<T>("name")`:
- `list({ where, select, orderBy, order, page, perPage })` returns `{ data, page, perPage, hasMore }`.
- `get(id)`, `create(data)`, `update(id, partialData)`, `delete(id)`.
- `where` takes `column: value` or `column: { eq | ne | gt | gte | lt | lte | contains | startsWith: value }`, `column: { in: [values] }` or `column: { isNull: true }`. `orderBy` is any column.
- Rows come back with their columns as stored: snake_case, booleans as 0/1, JSON as text (parse it). Type the row with these names.

## Queries (joins, totals, reports)
Write one SELECT in `db/queries/name.sql` with named parameters (`:since`) and call `pb.db.query<Row>("name", { since: "2026-01-01" })`, which returns `{ data }` (at most 1000 rows).
- In queries, per-user tables only contain the signed-in user's rows, and `:current_user` holds their id.
- Never prefix tables with `main.`, never read `sqlite_` tables, and use lowercase parameter names.
- Queries only read: all writes go through the table API.

## In components
Call the SDK through @tanstack/react-query (`useQuery`, `useMutation`, invalidate the list on success) and show loading, empty and error states. Errors are `PromoBuilderError` with `status`, `code` and `message`: show `message` in a toast.
