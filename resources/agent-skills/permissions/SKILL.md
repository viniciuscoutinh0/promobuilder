---
name: permissions
description: Load when only some people may see or change some data, as approvals (só o TI aprova), a manager who decides, each person sees their own and the manager sees all, an admin screen of the app, or who can do what.
---

# Roles and access rules

The platform signs people in; the app says what each one may do, and the gateway enforces it. Never decide access in the front end alone: hiding a button is comfort, not security, because anyone can call the API from the browser.

## 1. Declare the roles in app.config.json

```json
{
  "roles": {
    "aprovador": "Equipe de TI que aprova ou reprova as solicitações"
  },
  "tables": {
    "solicitacoes": {
      "access": "per-user",
      "managedBy": "aprovador",
      "managerColumns": ["status", "parecer", "responsavel_ti"]
    }
  }
}
```

- Role names: lowercase letters, digits and `_`, up to 40 characters, with a description of who holds it. `admin` is built in (never declare it): its holders give and take the app's roles, and the project owner always holds it. `admin` may also be used in `managedBy`.
- `managedBy` (a role or a list of roles) on a `per-user` table: everyone else still sees and changes only the rows they created; holders of the role read and change every row. Nobody deletes or creates rows in someone else's name.
- On a `shared` table (everyone already reads and changes every row), `managedBy` comes with `managerColumns` and only reserves those columns: everyone edits a product, only `gerente` changes its price. Only the row's creator or a manager of every row deletes it. `read-only` tables cannot be managed.
- `managerColumns`: only holders of the role write them, also when the row is created. For everyone else the column keeps the migration's DEFAULT, so give each one a DEFAULT (`status TEXT NOT NULL DEFAULT 'enviada'`). Sending a different value without the role answers 403; sending the value already stored passes.
- A table with `managedBy` must have `updated_by INTEGER` in its migration: the platform fills it with who changed the row last. Never write it from the app.

```sql
CREATE TABLE solicitacoes (
    id INTEGER PRIMARY KEY, owner_id INTEGER, updated_by INTEGER,
    titulo TEXT NOT NULL, setor TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'enviada', parecer TEXT, responsavel_ti TEXT,
    created_at TEXT NOT NULL, updated_at TEXT NOT NULL
) STRICT;
```

## Viewers: read without changing

`viewedBy` takes the same entries as `managedBy` (a role, or `{ "role", "match" }`), on `per-user` tables only: its holders read every row, or the rows they match, and change none. Use it for whoever only follows along: an auditor, IT that only watches the requests, a director who sees the department's orders.

```json
"pedidos": {
  "access": "per-user",
  "managedBy": [{ "match": { "gestor_email": "user.email" } }],
  "managerColumns": ["status", "comentario"],
  "viewedBy": ["ti"]
}
```

A viewer reaching a row they cannot change gets 404 on update and delete; show their screen without edit controls.

## Managers by a condition on the row

`managedBy` also takes entries with `match`: the person manages the rows whose columns equal their profile (`user.<field>`) or the scope of their role (`scope.<key>`).

```json
"pedidos": {
  "access": "per-user",
  "managerColumns": ["status", "parecer"],
  "managedBy": [
    "ti",
    { "role": "gestor", "match": { "setor": "user.department" } },
    { "match": { "gestor_email": "user.email" } }
  ]
}
```

- `ti`: every row. `gestor`: the rows of their own department (Entra). The entry without a role: the person named in the row's `gestor_email`, with no role to give, as the direct manager.
- Profile fields: `user.email`, `user.department`, `user.jobTitle`, `user.office`, `user.managerEmail`. A field the person lacks (null) matches nothing.
- Fill the matched columns from the profile, never from free text, so the values are equal: `setor: me.department`, `gestor_email: me.managerEmail`. Show them read-only, or as a fixed list when the profile is empty.
- `scope.<key>` needs a role: the app or the owner gives the role with a scope, as `pb.roles.assign({ email }, "gestor", { setor: "Compras" })`; a person may hold several scopes and manages the rows of each. Use it for what Entra does not know (the region of a store, a project).
- The matched columns must exist in the table, and the manager writes `managerColumns` only on the rows they match. Every rule also applies in `db/queries`.
- Nobody manages their own rows through a condition (no approving what you filed). The matched columns are set when the row is filed; afterwards only a manager of every row changes them. Values compare case-insensitively.
- The fake models profile conditions but not scopes, nor the other people's rows a manager reads in a per-user table: test those screens with the rows already in `tables`.

## 2. Show each person their screens

```ts
const me = await pb.user.me(); // { id, name, email, department, jobTitle, office, managerEmail, roles }
const isApprover = me.roles.includes("aprovador");
const isAdmin = me.roles.includes("admin");
```

- Use `me.roles` only to show or hide tabs and buttons. The rules above are what stop a person from reading or changing what they may not.
- The approver's list is the same `pb.db.table("solicitacoes").list()` call: the gateway returns every row to holders of the role and only their own rows to everyone else. Queries in `db/queries` follow the same rule.
- Never compare emails or names in code to decide who may do something (`me.email === "ti@..."`): give a role instead.
- Fill forms from the profile (`me.name`, `me.department`, `me.managerEmail`) as editable defaults; they come from Entra and may be null.

## 3. A permissions screen in the app

Every app with roles has a "Pessoas e permissões" screen, shown only to holders of `admin`:

```ts
const roles = await pb.roles.list();   // [{ name, description, holders: [{ email, groupId, groupName, scope, owner, canOpen }] }]
const groups = await pb.roles.groups(); // [{ id, name }] groups of the company
await pb.roles.assign({ email: "ana@promofarma.com.br" }, "aprovador");
await pb.roles.assign({ groupId: groups[0].id }, "aprovador"); // everyone in the group
await pb.roles.revoke({ email: "ana@promofarma.com.br" }, "aprovador");
```

- Prefer giving a role to a group (the IT team) over listing people.
- Emails must be of the company. A holder with `canOpen: false` has the role but cannot open the app yet: say so next to them.
- Roles are apart in the preview and in the published app; the owner can also manage them in the project, in Mais → Papéis.
- `pb.roles.assign` and `revoke` answer 403 for anyone without `admin`, and 422 for a role the app does not declare or an outside email: show the message in a toast.

## Public apps: anyone opens, some people read

When the owner opens the published app to anyone ("Qualquer pessoa, sem login"), visitors stay anonymous until they click "Entrar". The platform never knows who an anonymous visitor is, so a survey or a suggestion box can promise that answers are not linked to anyone.

```ts
const visitor = await pb.user.current(); // null: anonymous (pb.user.me() throws for them)
if (visitor === null) {
  // show the form; a "Entrar" button for the people who read the results
}
<Button onClick={() => pb.auth.signIn()}>Entrar</Button> // company login, then back to this page
<Button onClick={async () => { await pb.auth.signOut(); setVisitor(null); }}>Sair</Button> // anonymous again
```

- Show "Sair" whenever `pb.user.current()` is not null: whoever signed in (an admin on a shared computer, someone who wants to answer anonymously) must be able to leave. Never fake it by hiding screens: only `pb.auth.signOut()` ends the session.

- Anonymous answers go in a `per-user` table with `managedBy` (`["admin"]` or a role such as `"rh"`): the visitor creates the row, which has no owner, and never reads it back; holders of the role read every answer. Do not show the visitor anything that needs a list call on that table.
- The results screen asks for "Entrar", then shows only to holders of the role (`visitor.roles`). Lay out that "Entrar" screen as the sign-in screen of the design-system skill. The table rule is what protects the answers, not the hidden screen.
- In a `shared` table anonymous visitors read and write like anyone; `managerColumns` stay with the role.
- Anonymous visitors get 403 `sign_in_required` from roles and emails, and `not_granted` from company data that needs approval.
- Never ask for a name, email or anything that identifies the person in an anonymous form, and do not show the result of a group with fewer than 3 answers (or the minimum the person asked for): a small group points at someone.
- Tests: `installFakePb({ user: null, ... })` is an anonymous visitor.

## 4. Tests

The fake takes the roles, the person's roles and the table rules:

```ts
installFakePb({
  user: { id: 2, name: "Ana", email: "ana@promofarma.com.br", roles: [] },
  roles: { aprovador: "TI" },
  groups: [{ id: 1, name: "TI" }],
  tableRules: { solicitacoes: { managedBy: ["aprovador"], managerColumns: ["status", "parecer"] } },
  tables: { solicitacoes: [] },
});
```

Test that the approval controls only show for the role, and that a person without it gets the error when the API refuses.

## Example: approval by the direct manager

- The form saves `gestor_email` from `me.managerEmail` (read-only; when null, ask the person to pick their manager's email and warn that approval waits for it).
- `managedBy: [{ "match": { "gestor_email": "user.email" } }, "ti"]`, `managerColumns: ["status", "parecer"]`.
- Tab "Para aprovar": the same list call; show it when the list has rows that are not the person's own.

## Example: licence requests approved by IT

- `roles`: `aprovador` (IT). Table `solicitacoes` as above.
- Form: name and department filled from `pb.user.me()`; on submit, create the row and send the email to IT with `pb.email.send` when the project's emails are on.
- Tab "Aprovações" for `aprovador`: every request, filter by status, a panel to set status, parecer and responsável; on save, `pb.email.send` the decision to the requester (the row's email, saved when it was created).
- Tab "Minhas solicitações" for everyone: their own rows with the status.
- Screen "Pessoas e permissões" for `admin`: give `aprovador` to the IT group.
