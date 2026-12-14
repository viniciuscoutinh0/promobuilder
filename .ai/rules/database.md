---
paths:
    - "database/**"
---

# Database

## The platform database is SQLite

The platform runs on **SQLite** in dev and production: one file, `storage/app/platform/database.sqlite`, with `DB_JOURNAL_MODE=wal`, `DB_SYNCHRONOUS=normal` and `DB_BUSY_TIMEOUT=10000`. The test suite runs on `sqlite` `:memory:` (`phpunit.xml`). SQL Server only appears as the read-only connections to the company's systems (`DbConnection`, `HouseDatabase`), never as the platform database.

**What SQLite means here**

- One writer at a time. WAL lets reads run during a write, and a second writer waits up to the busy timeout. Keep transactions short: no HTTP call, model call or long loop inside `DB::transaction()`.
- `lockForUpdate()` adds nothing on SQLite, because the write lock covers the whole file. Keep it where a check-then-write must not race: it costs nothing here and documents the intent.
- No `enum()` column. Use `string()` and cast to a PHP enum in the model (`.ai/rules/app.md`).
- No `->after()` / `->first()` column positioning. It is MySQL only and does nothing here.
- No `whereFullText`. A `json()` column is stored as text: filter in PHP or add a real column, unless a `->where('column->key')` query was checked on SQLite.
- `boolean()` is stored as an integer. Always cast it to `bool` in `casts()`; never compare it with `'1'` or `'true'`.
- Collation: SQLite's `LIKE` ignores case for ASCII only and does not fold accents, so `CAFÉ` does not match `café`. This applies in production too. Make the query explicit in the Query class, for example `->whereRaw('lower(title) like ?', ['%'.Str::lower($search).'%'])`. Add a normalized column only when an index on it is needed for volume, and decide that on purpose.
- Changing a column (`->change()`) rebuilds the table on SQLite. Prefer adding a column.

**Structure**

- One migration per change; never edit a migration that is already committed/applied — add a new one.
- Always a real `down()`; anonymous-class migration style (`return new class extends Migration`).
- Foreign keys with `->constrained()` and an explicit `->cascadeOnDelete()`/`->nullOnDelete()`.
- Index every column used in a `where`/`orderBy` by a Query class.
- Money is `decimal(total, places)`, never `float`.
- Column and table names: `snake_case`, tables plural, FK `<singular>_id`, booleans `is_`/`has_`.

**Factories & seeders**

- Every model gets a factory (`database/factories/`), with named states for meaningful variations; factory attributes must be real columns — strict mode throws otherwise.
- `DatabaseSeeder` stays runnable and idempotent; demo data goes in its own seeder, never in a migration.

**Commands** (always inside Docker):
`docker compose exec -T <app_service> php artisan make:migration <name> --no-interaction`
`docker compose exec -T <app_service> php artisan migrate`
`migrate:fresh` is blocked in production by Essentials' `ProhibitDestructiveCommands` — never try to force it there.
