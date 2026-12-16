---
name: routines
description: Load when something must happen on a schedule, without anyone opening the app, like a weekly report by email, an alert when stock is low, a daily snapshot saved to a table, or marking overdue requests every morning.
---

# Routines

A routine is a JSON file the platform runs on a schedule, on the published app: it reads rows, then sends one email and/or writes to the app's tables. There is no code in a routine and no other way to run something on a schedule: never use setInterval, cron syntax or another service for this.

## The file

`routines/<name>.json` at the project root (not in src/), with a kebab-case name (`estoque-baixo`). Up to 20 routines. The build checks each one against the same build's tables, `db/queries` and `emails/`; a refused routine fails the build with the reason.

```json
{
  "description": "Avisa compras dos produtos com estoque abaixo do mínimo",
  "schedule": { "frequency": "weekly", "weekday": 1, "time": "08:00" },
  "read": { "table": "produtos", "where": { "estoque": { "lt": 10 } } },
  "actions": [
    { "email": { "template": "estoque-baixo", "to": ["compras@promofarma.com.br"], "vars": { "total": "{{count}}", "dia": "{{today}}" }, "attachRows": "produtos.csv" } },
    { "insert": { "table": "alertas", "values": { "produto": "{{row.nome}}", "dia": "{{today}}" } } },
    { "update": { "table": "produtos", "values": { "alertado": 1 } } }
  ]
}
```

- `description`: one line in pt-BR, shown to the person in Mais → Rotinas.
- `schedule`: `frequency` is `daily`, `weekly` (with `weekday`, 1 Monday to 7 Sunday) or `monthly` (with `monthDay`, 1 to 28); `time` is `"HH:MM"` in Brasília. Nothing more frequent than daily.
- `read`: exactly one source. It may find up to 500 rows; a run that finds more fails, so filter enough:
  - `{ "table": "<app table>", "where": {...} }`: `where` as in `pb.db.table().list()` (column: value or column: { eq, ne, gt, gte, lt, lte, contains, startsWith, in, isNull }).
  - `{ "query": "<db/queries name>", "params": {...} }`
  - `{ "dataset": "<company dataset>", "where": {...} }`
  - `{ "companyQuery": "<company named query>", "params": {...} }`: only company data approved for the project.
  - `where` and `params` take fixed values only, never placeholders (the build refuses them). For "the last 7 days", write a `db/queries` query with `date('now', '-7 days')`.
  - Each `params` value is one value of the parameter's type (a number for an integer parameter).
- `runWhen`: `"rows"` (the default: the actions run only when the read found rows, so an alert says nothing on a good day) or `"always"` (a report that also goes out empty).
- `actions`: 1 to 5, run in order:
  - `email`: one email per run, from a template in `emails/` (load the `email` skill to write it). `vars` takes every variable of the template, each of its type: a `number` variable takes a number or `"{{count}}"`, a `url` variable a fixed https address, other placeholders only `string` variables. `to`: company addresses written in the file. `attachRows` (optional): the rows read as a CSV file with that name; it is the way to list rows, since templates have no loops.
  - `insert`: one row in an app table for each row read.
  - `update`: changes each row read; only the table in `read.table`, by the row's id.
- Values: text, numbers, true/false, null, and placeholders: `{{count}}` (rows read), `{{today}}` (2026-12-15), `{{now}}` (date and time) and, in `insert` and `update`, `{{row.<column>}}` (a column of the row read). A placeholder alone keeps its type (`"{{count}}"` is a number, `"{{row.estoque}}"` is whatever the column holds); inside a text it becomes text (`"Semana de {{today}}"`).

## How it runs

- Only on the published app, after the project owner turns it on in Mais → Rotinas, with the owner's access: per-user tables show the owner's rows and the table rules apply as for the owner. Tell the person to publish and turn it on.
- Editors try it with "Executar no preview": the preview database, as themselves, and every email goes only to them. The result shows in the history a few seconds later.
- Emails need the project's emails on (Mais → E-mails).
- A run that fails stops there, keeps what it already wrote and tells the owner by email. Write routines that can run twice safely (`update` a flag, then filter on it in `read`).
- Changing a routine takes effect when the app is published again.

When a request is for something on a schedule, write the routine, any table, query or email template it needs, and say in the answer that the owner turns it on in Mais → Rotinas after publishing.
