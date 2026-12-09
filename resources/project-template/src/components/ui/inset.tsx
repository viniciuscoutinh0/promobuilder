import * as React from "react"
import { cn } from "cn"

/*
 * Inset: a muted frame holding a white panel, for data cards and tables.
 * The radii are concentric: frame radius = panel radius (8px) + frame padding (8px).
 *
 * <Inset>
 *   <InsetHeader>  title and actions, on the frame (optional)
 *   <InsetPanel>   the white panel
 *     <InsetSection>  full-bleed sections divided by a line; muted for a summary or a header strip
 *     <Table />       or a table, straight in the panel
 *   <InsetFooter>  totals, pagination, on the frame (optional)
 */
function Inset({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset"
      className={cn(
        "flex flex-col gap-2 rounded-[calc(var(--radius-lg)+--spacing(2))] bg-muted p-2 text-sm text-card-foreground ring-1 ring-foreground/10",
        className
      )}
      {...props}
    />
  )
}

function InsetHeader({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset-header"
      className={cn("flex min-h-8 items-center justify-between gap-3 px-2", className)}
      {...props}
    />
  )
}

function InsetTitle({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset-title"
      className={cn("font-heading text-sm font-medium", className)}
      {...props}
    />
  )
}

function InsetPanel({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset-panel"
      className={cn(
        "flex flex-col divide-y overflow-hidden rounded-lg bg-card shadow-xs ring-1 ring-foreground/10",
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

function InsetFooter({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset-footer"
      className={cn("flex min-h-8 items-center justify-between gap-3 px-2 text-muted-foreground", className)}
      {...props}
    />
  )
}

export { Inset, InsetHeader, InsetTitle, InsetPanel, InsetSection, InsetFooter }
