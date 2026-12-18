---
name: crud-page
description: Load before building a screen that lists records and lets people create, edit or delete them (cadastros, controles, registros).
---

# List, create, edit and delete

Also load `sqlite-data` (where the records live), `forms` (the create/edit form), `design-system` and `testing` (test the filters, the form validation and the row formatting).

Structure of the page:
1. Header: title, one-line description and a primary "Novo <item>" button.
2. The list in an `Inset` (see the design-system skill): `<Inset><InsetPanel>`, then
   - an `InsetSection` with the list title, the count, a search Input (debounced, filters on the server with `contains`) and the filters that matter for the domain (Select of loja, status...);
   - the `Table` straight in the panel. Format values for people: money in BRL, dates as dd/MM/yyyy, booleans as Badge. The last column holds a DropdownMenu with "Editar" and "Excluir";
   - an `InsetSection` with the pagination, "Anterior"/"Próxima" driven by `page` and `hasMore`.
3. Create and edit open the same form in a Dialog (Sheet on mobile is fine).
4. Delete asks for confirmation in an AlertDialog that names the record ("Excluir o produto Dipirona 1G?"), then shows a toast.

States, all inside the same panel in place of the table rows (never a separate `Card`): Skeleton rows while loading, an empty state with the "Novo" button when there are no records, a different empty text when the search finds nothing, and an error message with "Tentar novamente".

Data: one `useQuery` per list keyed by its filters and page; mutations invalidate that key. Keep the types of a row in one place (src/types or next to the page) and reuse them in the table and the form.
