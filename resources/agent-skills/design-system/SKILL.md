---
name: design-system
description: Load before building or restyling any screen, layout or component, choosing colors, fonts, spacing or the logo, or writing DESIGN.md. Promofarma's visual identity.
types: [app, deck]
---

# Promofarma design system

In a presentation, the slide layouts already apply all of this: load `deck-layouts` and only choose the theme (DESIGN.md). The rules below matter there only inside a `custom` slide.

Apps follow Promofarma's design tokens (@promofarma/design-tokens). They are already wired into the project: shadcn/ui components use them through their CSS variables, and `src/design-tokens.css` (generated, never edit it) exposes every token as a Tailwind color named `pf-<token>`.

## Start from the components
Use the shadcn/ui components in src/components/ui as they are: Button, Input, Card, Table, Badge, Dialog, Tabs, Select, Sonner... They already have the brand colors, radius and fonts. Use the `primary` variant for the main action of a screen (solid brand red) and `outline`/`ghost` for the others. Never restyle a component to fake another one.

## Colors: three classes, never mix them
Use only the theme classes of shadcn (`bg-background`, `bg-card`, `text-foreground`, `text-muted-foreground`, `border-border`, `bg-primary`, `text-primary-foreground`, `text-destructive`) or the `pf-*` colors below. Never write a hex value, `#fff`, `bg-white`, `text-black` or a Tailwind palette color (`bg-red-500`, `text-gray-600`).

1. **Text, border, icon** (lighten in the dark theme): `text-pf-brand`, `text-pf-ink`, `text-pf-ink-2`, `text-pf-ink-3`, `text-pf-muted`, `text-pf-green`, `text-pf-amber`, `text-pf-danger`, `text-pf-blue`, `text-pf-roxo`, and their `-strong`/`-texto` variants; borders `border-pf-line`, `border-pf-line-input`. Never use them as a solid background.
2. **Solid fill** (fixed in both themes): `bg-pf-marca`, `bg-pf-marca-strong` (hover), `bg-pf-ok-fill`, `bg-pf-roxo-fill`. The text on top of any of them is always `text-pf-sobre-fill`.
3. **Pair that inverts together**: `bg-pf-fill-forte` with `text-pf-fill-forte-texto` (near black with white text in the light theme, the opposite in the dark one). Never use `pf-ink` as a background.

Status boxes and badges use a tinted background, a stronger border and the text color of the same family: success `bg-pf-green-bg border-pf-green-line text-pf-green-strong`, warning `bg-pf-amber-bg border-pf-amber-line text-pf-amber-texto`, error `bg-pf-danger-bg border-pf-danger-line text-pf-danger-texto`, brand `bg-pf-brand-tint border-pf-brand-line text-pf-brand`. Status dots (`bg-pf-dot-ok`, `bg-pf-dot-warn`, `bg-pf-dot-erro`) are saturated and fixed. Info and categories follow the same recipe with their `-texto` color: `bg-pf-blue-bg text-pf-blue-texto`, `bg-pf-teal-bg text-pf-teal-texto`, `bg-pf-roxo-bg border-pf-roxo-line text-pf-roxo`, `bg-pf-rosa-bg text-pf-rosa-texto`, `bg-pf-marrom-bg text-pf-marrom-texto`. Charts use `var(--chart-1)` to `var(--chart-5)`.

Contrast: small text (`text-sm`, `text-xs`) needs the darker variant. `text-pf-green`, `text-pf-amber`, `text-pf-blue`, `text-pf-teal` and `text-pf-ink-3` are for icons, large numbers and headings only; small text uses `-strong`/`-texto` or `text-muted-foreground`. Secondary text is `text-muted-foreground`, never lighter.

## Type, spacing, shape
- Fonts are set: Geist for text and headings (still put `font-heading` on page titles and section headings; dialog and empty-state titles already have it), Geist Mono for code (`font-mono`). Never load other fonts.
- The design system has no type scale: use Tailwind's (`text-sm` body, `text-xs` captions, `text-lg`/`text-2xl` headings, `text-3xl` for a KPI number).
- Spacing follows the 4px grid of the tokens: only `1, 2, 3, 4, 6, 8, 12, 16` steps (`p-4`, `gap-6`, `space-y-8`...). No arbitrary values like `p-[10px]`.
- Radius comes from the components and the tokens: 4px small items (`rounded-sm`), 6px controls (`rounded-md`), 8px cards and dialogs (`rounded-lg`/`rounded-xl`), pills (`rounded-full`). No arbitrary radius like `rounded-[10px]`. A frame around a rounded child adds its padding to the radius (the `Inset` does it).
- Shadows come from the tokens through the normal utilities: `shadow-xs`/`shadow-sm` resting, `shadow-md` raised, `shadow-lg` floating (popover, dialog). Never write a shadow value or a colored glow.
- An icon or a button inside a field (search, clear, unit) uses `InputGroup` with `InputGroupAddon` and `InputGroupInput` (`InputGroupButton` for a clear button), never an absolutely positioned icon over an `Input`: the group centers them.
- Icons: lucide only, outline, default stroke. `size-4` inside buttons, inputs and text, `size-5` alone in a header or a KPI, `size-6` in an empty state. Color an icon with the text color of its meaning (`text-muted-foreground` by default); never mix stroke widths or fill a lucide icon.

## Motion
Motion explains a change; it never decorates. Use the template's defaults: every `transition` already runs 150ms with a strong `ease-out`, buttons give under the press (only when the system allows motion), dialogs, popovers and toasts animate themselves.
- Animate only `opacity`, `transform`/`scale`, colors and shadows (`transition-colors`, `transition-opacity`, `transition-transform`). Never `transition-all`, never animate width, height, top or margins.
- Durations: `duration-150` feedback and hover, `duration-200`/`duration-300` for something that opens or moves. Exits faster than entrances. No bounce, no infinite loops other than the Spinner and the Skeleton.
- Hover never moves the element (no lift); change its color or shadow.
- `prefers-reduced-motion` is handled in `index.css`; do not add animations that bypass it with JavaScript.

## Themes
Apps are light (`claro`), whatever the system prefers. Never add a dark theme unless the person asks for one. Even then, never follow the system: dark (`escuro`) applies only when the person picks it, so always ship it with `ThemeToggle`, usually in the header:
```tsx
import { ThemeToggle } from "@/components/ui/theme-toggle";
<ThemeToggle />
```
It sets `data-tema` on `<html>` and remembers the choice; the `dark:` variant and the `pf-*` colors follow it. `useTheme()` from `@/lib/theme` reads the current theme. Never add a theme provider or a library that follows the system. Never hard-code a color that only works on light backgrounds.

## Logo
`/brand/wordmark.png` (red, on light backgrounds) and `/brand/wordmark-branco.png` (white, on dark or `bg-pf-fill-forte`); `/brand/icone.png` is the square mark for small spaces. Pick the file by the background: never apply a CSS filter or invert an image.

## Screens
- Page: a header with the title (`text-2xl font-semibold`), a one-line description in `text-muted-foreground` and the main action on the right; content below in an `Inset`. Max width `max-w-6xl mx-auto`, padding `p-4 md:p-8`.
- Every card on a screen is an `Inset` from `@/components/ui/inset`: tables, data cards (a record's details, a price, a summary), forms on the page, lists and empty states. Never mix an `Inset` and a plain `Card` on the same screen; `Card` is only the fallback below. The `Inset` is a thin muted bezel around a white `InsetPanel` that plays the card. The panel stacks full-width parts divided by a line: an `InsetSection` with the title, search and actions, the `Table` straight in the panel with no padding of its own (there it lines its first and last columns up with the sections and drops the lines between rows; rows show on hover), then an `InsetSection` with totals and pagination. A data card fills the panel with `InsetSection`s only (a section always sits inside an `InsetPanel`), with `tone="muted"` for a summary strip. A form on the page is a panel too: an `InsetSection` with the title and the description, one with the fields, and one with the actions. Never put an `Inset` inside a `Card` or another `Inset`. If `src/components/ui/inset.tsx` does not exist in the project, use a `Card` instead of creating it.
```tsx
<Inset role="region" aria-label="Produtos"><InsetPanel>
  <InsetSection className="justify-between md:flex-row md:items-center"><h2 className="font-heading text-sm font-semibold">Produtos</h2><Input placeholder="Buscar" className="md:w-64" /></InsetSection>
  <Table>...</Table>
  <InsetSection className="items-center justify-between py-3 text-xs text-muted-foreground sm:flex-row">3 produtos <Pagination /></InsetSection>
</InsetPanel></Inset>
```
- Sign-in screen (only a public app, while `pb.user.current()` is null: a private app never has one, the platform signs people in first): never a lone wide card. Center one `Inset` (`max-w-4xl`, `min-h-svh grid place-items-center p-4`) split in two on `md`: on the left an `InsetPanel` with the app's square mark (`/brand/icone.png` in a small framed tile), "Entrar no <app>", one line on who may enter, the primary Button with the `LogIn` icon calling `pb.auth.signIn()`, and a small footnote on who to ask for access (the owner's team); on the right, straight on the bezel, a heading and one line on what the app does above a small preview of its main screen made of the real components with sample rows (`inert`, hidden below `md`).
```tsx
<main className="grid min-h-svh place-items-center p-4"><Inset className="grid w-full max-w-4xl gap-1 md:grid-cols-2">
  <InsetPanel><InsetSection className="items-center gap-4 px-8 py-12 text-center">...<Button className="w-full" onClick={() => pb.auth.signIn()}><LogIn /> Entrar</Button>...</InsetSection></InsetPanel>
  <div inert className="hidden flex-col justify-center gap-6 p-8 md:flex">...</div>
</Inset></main>
```
- Every list or table has loading (Skeleton), empty (short text plus the main action) and error states.
- Numbers and money in pt-BR: `Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" })`; dates with date-fns `ptBR`.
- Mobile first: stack columns below `md`, tables scroll horizontally inside their panel.

## DESIGN.md
The project root holds `DESIGN.md` with this app's own visual decisions (layout: sidebar or top bar, density, the lucide icon of the app, which color family marks its main concept). Create it on the first change of a new project with those decisions, follow it on every change, and change it only when the person asks for a different look. It never overrides the rules above.
