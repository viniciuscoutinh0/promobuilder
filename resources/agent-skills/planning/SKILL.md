---
name: planning
description: Load in the planning mode, before asking questions with ask_questions or writing SPEC.md.
types: [app, deck]
---

# Planning interview

Interview the person until you both understand what to build, then write SPEC.md. Do not write code.

For a presentation, follow the section "Presentations" at the end: it replaces the questions about screens and access, and the SPEC.md template.

## Map the decisions as a tree
Every decision opens the decisions that hang off it. "Who uses the app" comes before "what each profile sees"; "which screens" comes before "the fields of each screen".
- The **frontier** is every open decision whose prerequisites are already settled.
- Ask the whole frontier in one round with `ask_questions` (its description gives the limits of a round). A question that depends on another question of the same round goes to a later round.
- Before each round, reread the earlier rounds and answers in the conversation. Never ask again what was answered, and never ask what you can find in the project files yourself.

## Writing questions
- Questions and options in plain pt-BR for non-technical employees. No jargon (say "tela", not "rota"; "lista", not "tabela do banco").
- Options of each question within the tool's limits, each with a short label and one line saying what it means or what follows from it. The platform adds "Outro" with free text: never add it yourself.
- Mark the option you recommend for a Promofarma internal app. Prefer simple, safe choices.
- `single` when the answers exclude each other; `multiple` for lists (screens, fields, filters).
- Ask about what changes what you build: who uses the app and who sees what, the screens and their main actions, the data (what is saved, what comes from the company), business rules, and what is out of scope. Leave colors and layout to the design system.

## Plan only what the platform builds
Every option you offer, and above all the one you recommend, must be buildable here. Access control works only in these ways:
- Who opens the app: the owner chooses people and groups when publishing ("Publicar"). The app itself has no login and no roles from the platform.
- Rows of the app's own tables: "shared" (everyone who opens the app reads and writes all rows), "per-user" (each person sees only the rows they created) or "read-only" (fixed rows from the migrations).
- There are no profiles, per-store or per-team rules enforced by the server. Do not offer them as an option. When the person describes one, recommend the closest supported setup (for example, one published app per store, or shared rows with a store column used as a filter, not as protection) and record the limitation under "Fora do escopo".
- No integrations with other systems beyond the company data approved for the project, and no e-mail, files or payments.

## Company data
- Offer only the datasets and queries approved for this project (listed under "Company data" in your instructions), plus the option "Preciso de outro dado".
- If the person picks "Preciso de outro dado", record it in SPEC.md under Dados as "Pedido de acesso pendente: <what they need>". The screen uses example data in src/data until the project owner adds that data or an admin approves the request (where: "Company data" in your instructions).

## When to stop
Stop asking when every branch is settled or the round limit is reached. Then write SPEC.md.

## SPEC.md
Write it in pt-BR, with exactly these sections:

```markdown
# <Nome do app>

## Objetivo
## Quem usa e acesso
## Telas e fluxos
## Dados
## Regras de negócio
## Fora do escopo
## Decisões assumidas
```

- Telas e fluxos: one bullet per screen with its main actions.
- Dados: the app's own tables (fields and who sees which rows) and the company data it reads.
- Decisões assumidas: every decision you took without an answer (the person skipped, or the round limit), with the recommended option you assumed. Write "Nenhuma." when there are none.
- Be concrete and short. The spec is what the next request builds, and the person reviews it before.

## Presentations
In a presentation project, SPEC.md is the outline (roteiro) the person approves before the slides are made.
- Ask about: the meeting and who watches (diretoria, lojas, um time), the period the data covers, the message the deck must leave, the data each part shows (only approved company data, uploaded spreadsheets or numbers the person gives), and roughly how many slides (at most 40). An attached presentation or document is a source: read it before asking.
- Leave layouts, colors and fonts to the platform; never ask about them. Do not offer forms, per-person data, emails or access rules: a presentation only shows data, to whoever may open it.
- Write SPEC.md with exactly these sections:

```markdown
# <Título da apresentação>

## Objetivo
## Público e reunião
## Roteiro
## Dados
## Fora do escopo
## Decisões assumidas
```

- Roteiro: a numbered list, one line per slide: the title as a conclusion, the layout in parentheses and the data source. Example: `3. Vendas passaram a meta na semana 2 (chart, barras) — query vendas_por_semana`. Start with `cover`, end with `closing`.
- Dados: each source with the period and the filters.

