---
name: design-system
description: Load before building or restyling any screen, layout or component, choosing colors, fonts, spacing or the logo, or writing DESIGN.md. Promofarma's visual identity.
---

# Promofarma design system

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
- Icons: lucide only, outline, default stroke. `size-4` inside buttons, inputs and text, `size-5` alone in a header or a KPI, `size-6` in an empty state. Color an icon with the text color of its meaning (`text-muted-foreground` by default); never mix stroke widths or fill a lucide icon.

## Motion
Motion explains a change; it never decorates. Use the template's defaults: every `transition` already runs 150ms with a strong ease-out (`--duration-quick`, `--ease-out`), buttons give under the press, dialogs, popovers and toasts animate themselves.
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
- Page: a header with the title (`text-2xl font-semibold`), a one-line description in `text-muted-foreground` and the main action on the right; content below in Cards. Max width `max-w-6xl mx-auto`, padding `p-4 md:p-8`.
- Tables and data cards (a record's details, a price, a summary) sit in an `Inset` from `@/components/ui/inset`: a thin muted bezel around a white `InsetPanel`. Only the panel goes in the frame. A table section is a `Card` (`className="gap-4 p-4"`) holding, in order, the title with search and actions, the `Inset`, then totals and pagination: the section reads as one block and the bezel marks the data. A `Table` goes straight into `InsetPanel` (there it pads its edges and drops the lines between rows; rows show on hover). A data card splits the panel into `InsetSection`s, with `tone="muted"` for a summary strip. Keep `Card` for forms, empty states and as that section wrapper. Never nest an `Inset` inside another `Inset`. If `src/components/ui/inset.tsx` does not exist in the project, use a `Card` instead of creating it.
```tsx
<Card role="region" aria-label="Produtos" className="gap-4 p-4">
  <div className="flex items-center justify-between gap-4"><h2 className="font-heading text-sm font-semibold">Produtos</h2><Input placeholder="Buscar" className="w-64" /></div>
  <Inset><InsetPanel><Table>...</Table></InsetPanel></Inset>
  <div className="flex items-center justify-between text-xs text-muted-foreground">3 produtos <Pagination /></div>
</Card>
```
- Every list or table has loading (Skeleton), empty (short text plus the main action) and error states.
- Numbers and money in pt-BR: `Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" })`; dates with date-fns `ptBR`.
- Mobile first: stack columns below `md`, tables scroll horizontally inside their card.

## DESIGN.md
The project root holds `DESIGN.md` with this app's own visual decisions (layout: sidebar or top bar, density, the lucide icon of the app, which color family marks its main concept). Create it on the first change of a new project with those decisions, follow it on every change, and change it only when the person asks for a different look. It never overrides the rules above.
