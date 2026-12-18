---
name: forms
description: Load before building or changing a form, input validation or a create/edit dialog.
---

# Forms

- Use react-hook-form with zod: `useForm<FormValues>({ resolver: zodResolver(schema), defaultValues })`. Define the schema once and derive the type with `z.infer<typeof schema>`.
- Build fields with the shadcn Field components (`@/components/ui/field`) and react-hook-form's `Controller`, so every field shows its label and its error below it:
  ```tsx
  <Controller name="name" control={form.control} render={({ field, fieldState }) => (
    <Field data-invalid={fieldState.invalid}>
      <FieldLabel htmlFor="name">Nome</FieldLabel>
      <Input id="name" aria-invalid={fieldState.invalid} {...field} />
      {fieldState.invalid && <FieldError errors={[fieldState.error]} />}
    </Field>
  )} />
  ```
  Group fields in `FieldGroup`; use `FieldDescription` for a hint under a field.
- Validation messages are in pt-BR and say how to fix the value: "Informe o nome do produto", "A quantidade deve ser maior que zero".
- Numbers: `z.number({ error: "Informe a quantidade" })` with `.positive()`/`.min()`, never `z.coerce.number()` (with zod 4 its input type is `unknown` and the resolver fails the type check). Convert in the input:
  ```tsx
  <Input type="number" name={field.name} ref={field.ref} onBlur={field.onBlur}
    value={Number.isNaN(field.value) ? "" : field.value}
    onChange={(event) => field.onChange(event.target.valueAsNumber)} />
  ```
  Money typed in reais is stored in cents (`Math.round(value * 100)`). Dates: `z.string().date()` or a Calendar in a Popover.
- Optional text fields: `z.string().trim().optional()`; send `null` instead of an empty string.
- Choices from a fixed list: Select or RadioGroup with a zod enum; never a free text field.
- Submit through a `useMutation`: disable the submit button and show "Salvando..." while pending, show a sonner toast on success ("Produto salvo.") and on error (the error's message), reset or close the form on success and invalidate the list that shows the data.
- A form on the page (not in a Dialog) sits in an `Inset` like every card (see the design-system skill), never a `Card`: one `InsetPanel` with an `InsetSection` for the title and description, one per group of fields, and one for the actions.
- Long forms are split in sections with a heading each (on the page, one `InsetSection` per section); keep the main button at the end, aligned right on desktop and full width on mobile.
- Create and edit share one form component that receives the initial values.
