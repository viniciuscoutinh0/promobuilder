---
paths:
    - "resources/views/**"
---

# Views

## Flux Pro first, Tailwind v4, layout via partials

Stack: Flux **Pro** 2.x + Tailwind **v4** (CSS-first, `resources/css/app.css` — no `tailwind.config.js`) + Livewire v4 class-based components (`app/Livewire/` + `resources/views/livewire/`).

**Flux first**

- Look for a `<flux:*>` component before writing raw HTML or hand-styled markup. Pro is licensed here, so the full set (accordion, autocomplete, calendar, card, chart, command, editor, kanban, modal, table, timeline, etc.) is available. Don't enumerate from memory — confirm the component exists and its real API with `search-docs` instead of guessing props.
- Forms use the `<flux:field>` / `<flux:label>` / input / `<flux:error name="form.field" />` composition. Prefer the input's own `label` / `description` / `badge` props when they cover the case; drop to the explicit field composition only when you need the extra control — never a bare `<input>` with utility classes. Check the current API with `search-docs`.
- Style a Flux component through its own props (`variant`, `size`, `icon`) first; add utility classes only for layout (spacing, grid, width).
- Icons are Heroicons by default — copy exact names from heroicons.com, never invent one. Always render them with `variant="solid"` or `variant="mini"` (never the default outline): `mini` inline, in buttons and in text; `solid` for large standalone icons (empty states). Components whose own default is outline (`flux:navbar.item`, `flux:navlist.item`, `flux:sidebar.item`, `flux:tab`, `flux:command.item`) take `icon:variant="mini"`; `tests/Feature/Views/FluxVariantTest.php` guards them. The `micro` that `flux:button` picks for small buttons is part of the solid family and stays. A toggled state (a vote, a pressed filter) shows through the button variant and `aria-pressed`, never by swapping outline for solid. A Lucide icon must be imported first: `php artisan flux:icon <name>`.
- Every `<flux:select>` uses `variant="listbox"` (add `searchable` when the list is long or the person looks a name up), never `combobox` or the default native `<select>`: the native one looks different per browser and ignores the dark theme in its dropdown. `tests/Feature/Views/FluxVariantTest.php` guards it.
- Every avatar of a person is a circle: `<flux:avatar circle …>`, `<flux:profile circle …>` and `<flux:sidebar.profile circle …>`, with the person's `name` and `initials` (or `src`). Square avatars stay for things, not people (a file kind's icon). `tests/Feature/Views/FluxVariantTest.php` guards it.
- Every card is a soft inset card, never the plain default: `<flux:card body="inset" variant="soft">` with a `<flux:card.header>` (a `<flux:card.heading>` naming the content, an optional `<flux:card.subheading>`) and the content in a `<flux:card.body>`. A KPI card takes `size="sm"`, its label as the heading and its number in the body. A section heading that used to sit above a card goes into that card's header.
- Every table sits in a soft inset card: `<flux:card body="inset" variant="soft">` → `<flux:card.body>` → `<flux:table bleed>`. The table is full-bleed: `bleed` runs its rows out to the panel's edges and lines the first and last cells up with the panel padding, so never add padding or negative margins by hand. The page heading and the framing controls (period, sort) stay above the card. Up to 3 narrowing filters sit above the card too; with more than 3, group them in a "Filtros" dropdown in `<flux:card.actions>`: a `size="sm" icon="funnel"` button with an accent badge counting the filters in use, a `<flux:popover>` that lays the labeled fields in a grid (two columns from `sm`, so it fits the viewport), and a ghost "Limpar filtros" button beside it while any filter is in use. One row of five selects makes people scan every control to find the one they need (Hick's Law). The card opens with a `<flux:card.header>`: a `<flux:card.heading>` that names what the list shows right now (the active filter or search, not a copy of the page title) and a `<flux:card.subheading>` with the count (`total()` for a paginator). A filter state that has a color (a status) goes in `<flux:card.actions>` as the same badge used elsewhere. The component resolves filter labels; the view only prints them. A full-height data grid that fills its panel edge to edge (the app database explorer) is the one exception.
- Row actions in a table always live in a dropdown, even when there is only one: a `<flux:dropdown position="bottom" align="end">` with a `size="sm" variant="ghost" icon="ellipsis-horizontal"` button (with `aria-label`) and a `<flux:menu>` of `<flux:menu.item>`s. Destructive items take `variant="danger"`, sit after a `<flux:menu.separator />`, and keep their `wire:confirm`. Never put loose buttons in a table cell.
- Only build a Blade component when no Flux component fits, or when composing several Flux components into a repeated project-specific block.

**Blade vs Livewire**

- Livewire component = has server state or actions. Blade component (`resources/views/components/`) = presentation only, no state. Do not create a Livewire component just to render static markup.
- Page layout lives in `resources/views/layouts/app.blade.php`, composed from `<x-partials.head />` / `<x-partials.body>`. Add global assets/meta in those partials, never inline in a page.
- `<body>` carries Flux's own baseline (`min-h-screen bg-white dark:bg-zinc-800 antialiased`) via `$attributes->merge()` in `partials/body.blade.php`; `@fluxAppearance` in the head puts the `dark` class on `<html>`. A page adds classes by passing them to `<x-partials.body class="…">`, never by editing that default.
- **Two surfaces, one per role.** The sidebar is the app chrome: `bg-zinc-50 dark:bg-zinc-900` (set once in `navigation/sidebar.blade.php`). Every page inside the layout sits on the body surface (`bg-white dark:bg-zinc-800`) and never paints its root with a background of its own, so all pages look alike and stand apart from the sidebar. Panels inside a page (cards, the project canvas, editors) set their own surface. Pages outside the sidebar layout (login, app unavailable) may use the chrome color as their backdrop.
- A full-page component's title comes from `#[Title]` on the class; the layout must forward it (`<x-partials.head :title="$title ?? null" />`) because a Blade component does not inherit variables from its parent scope.
- Views hold no queries and no business logic: read a computed property (`$this->orders` → `$orders`), never call the model or a Query from Blade. Strict mode makes a lazy load in Blade throw.

**Tailwind v4**

- Theme tokens go in the `@theme` blocks in `app.css`; do not add a v3-style config file.
- **Grey ramp is Flux's default `zinc`.** Keep writing `zinc-*` utilities (`bg-zinc-50`, `border-zinc-200`) so custom surfaces match the Flux components. Never mix `gray-*`, `slate-*`, `stone-*`, or `neutral-*` into the UI — they drift away from the Flux surfaces.
- **Accent is rose**, mapped once as `--color-accent` / `--color-accent-content` / `--color-accent-foreground` (with a lighter `accent-content` under `.dark` for contrast). Reach for the accent through Flux (`variant="primary"`, `color="accent"`) or the `accent` utilities — never hardcode `rose-*` in a template, or a future palette change misses it.
- Semantic colors (success, warning, danger) stay their own hues (`flux:badge color="green"`, `variant="danger"`) and are not the accent.
- Every surface pairs light and dark (`bg-white dark:bg-zinc-800`). The one allowed exception is an **identity band** — a hero or marketing section that deliberately commits to a single look (the cosmic hero on `welcome`). Fix its palette explicitly and say so in a comment; never reach that state by forgetting the `dark:` half.
- Decorative layers are `aria-hidden="true"` and `pointer-events-none`, and any animation is gated behind `motion-safe:` so `prefers-reduced-motion` kills it.
- Motion uses the tokens and `t-*` snippets in `resources/css/transitions.css` (from the transitions-dev skill): reference `var(--duration-*)` / `var(--ease-*)` instead of ad-hoc values, keep each snippet's `prefers-reduced-motion` block, and leave the motion of Flux components (dropdown, modal, toast, switch) alone. No effect for waits under 2 s; a thinking indicator from 2 s; a border beam from 3 s.
- Arbitrary values are for what has no scale step — radial gradients, inset shadows, animation durations. Spacing, colors from the ramp and type sizes always use the scale.
- Dark mode is the `.dark` class variant (`@custom-variant dark` in `app.css`) driven by `@fluxAppearance` in the head — this assumes Flux's appearance/theme mode is configured. Every custom color pairs with a `dark:` variant; Flux components already handle their own.
- Prefer Flux tokens/variants over ad-hoc palette values; keep arbitrary values (`[13px]`) out unless there is no scale step.

After changing assets the user must run the project's asset build (`npm run dev` / `npm run build`, or the container equivalent such as `docker compose exec -T <app_service> npm run build`).
- A tab of the project's Mais panel follows one shape: `h-full overflow-y-auto p-4`, then `mx-auto max-w-3xl space-y-6`, a `flux:heading size="lg" level="2"` with a line of `flux:text`, and one `flux:card body="inset" variant="soft"` per section (heading with the count, subheading with the hint). A list of items inside it uses `<x-tile.grid>` and `<x-tile>`; an empty list uses `<x-empty-state>`. Banco is the exception: it is a table editor with its own sidebar.
