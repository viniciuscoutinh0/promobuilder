import * as React from "react"
import { cn } from "cn"

function Inset({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset"
      className={cn(
        "rounded-[calc(var(--radius-lg)+var(--inset-pad))] bg-muted p-(--inset-pad) text-sm text-card-foreground ring-1 ring-foreground/10 [--inset-gutter:--spacing(4)] [--inset-pad:--spacing(1)] dark:ring-foreground/15",
        className
      )}
      {...props}
    />
  )
}

// The panel plays the card. Its sections and its own full-width table share the Inset's gutter, so
// the table's first and last columns line up with the sections' content.
function InsetPanel({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="inset-panel"
      className={cn(
        "flex flex-col divide-y overflow-hidden rounded-lg bg-card shadow-xs ring-1 ring-foreground/10 dark:ring-foreground/15",
        "[&>[data-slot=table-container]_th]:text-muted-foreground [&>[data-slot=table-container]_th:first-child]:pl-(--inset-gutter) [&>[data-slot=table-container]_th:last-child]:pr-(--inset-gutter) [&>[data-slot=table-container]_thead_tr]:hover:bg-transparent",
        "[&>[data-slot=table-container]_td]:py-3 [&>[data-slot=table-container]_td:first-child]:pl-(--inset-gutter) [&>[data-slot=table-container]_td:last-child]:pr-(--inset-gutter) [&>[data-slot=table-container]_tbody_tr]:border-0",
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
      className={cn("flex flex-col gap-3 p-(--inset-gutter) data-[tone=muted]:bg-pf-chip-bg", className)}
      {...props}
    />
  )
}

export { Inset, InsetPanel, InsetSection }
