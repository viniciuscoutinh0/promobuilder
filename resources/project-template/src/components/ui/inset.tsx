import * as React from "react"
import { cn } from "cn"

/*
 * Inset: a thin muted bezel around a white panel, for tables and data cards.
 * The panel plays the card: a toolbar section, the table full width, a pagination section.
 * The radii are concentric: frame radius = panel radius (8px) + frame padding (4px).
 *
 * <Inset>
 *   <InsetPanel>
 *     <Table />          a table straight in the panel (it pads its edges and drops the row lines there)
 *     <InsetSection />   or full-width sections divided by a line; tone="muted" for a summary strip
 */
function Inset({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset"
      className={cn(
        "rounded-[calc(var(--radius-lg)+--spacing(1))] bg-muted p-1 text-sm text-card-foreground ring-1 ring-foreground/10 dark:ring-foreground/15",
        className
      )}
      {...props}
    />
  )
}

function InsetPanel({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset-panel"
      className={cn(
        "flex flex-col divide-y overflow-hidden rounded-lg bg-card shadow-xs ring-1 ring-foreground/10 dark:ring-foreground/15",
        className
      )}
      {...props}
    />
  )
}

function InsetSection({
  className,
  tone = "default",
  ...props
}: React.ComponentProps<"div"> & { tone?: "default" | "muted" }) {
  return (
    <div
      data-slot="inset-section"
      data-tone={tone}
      className={cn("flex flex-col gap-3 p-4 data-[tone=muted]:bg-pf-chip-bg", className)}
      {...props}
    />
  )
}

export { Inset, InsetPanel, InsetSection }
