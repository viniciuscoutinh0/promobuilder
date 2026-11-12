---
paths:
    - "app/Livewire/**"
---

# Livewire

## Livewire: queries in computed props, Form objects for long forms

Livewire v4, class-based components (`config/livewire.php` → `make_command.type = 'class'`): class in `app/Livewire/`, view in `resources/views/livewire/`. Create with `php artisan make:livewire <Name> --no-interaction` (a Pest test is generated too).

**Queries always in computed properties**

- Every data read goes in a `#[Computed]` method — prefer this over `mount()`, over assigning to a public property, and over inline reads in the view. Load initial state in `mount()` only when it's genuinely per-instance setup, not a query result.
- Public properties hold only state/filters (ids, search, sort, page), which are serialized on every request; a Model/Collection in a public property bloats the payload.
- Computed results are memoized per request, so use `$this->posts` freely in the class and `$this->posts` in the view.
- `#[Computed(persist: true)]` caches across requests only for stable data. It keys the cache per component and per computed name, so avoid it on props that depend on parameters or per-user scope, and always invalidate with `unset($this->posts)` after any write.
- Non-trivial reads go through a Query class (see the Services/Queries rule); the computed prop just calls it.

```php
#[Computed]
public function orders(): LengthAwarePaginator
{
    return app(PendingOrdersQuery::class)->handle($this->search, $this->status);
}
```

**Long forms use Form objects**

- 3+ fields, or any form with validation rules: extract to `app/Livewire/Forms/<Name>Form.php` extending `Livewire\Form`.
- Component declares `public PostForm $form;`; the view binds `wire:model="form.title"` and shows `@error('form.title')`.
- Form properties are named after the wire payload, so `snake_case`: `public ?int $account_id`, bound as `wire:model="form.account_id"`. See the Naming rule below.
- The Form holds the model being edited (`#[Locked] public ?Post $post = null`), not its id — `$this->form->post === null` is what tells create from update.

## CRUD splits into Index, Create and Edit

A domain with CRUD gets three components — `app/Livewire/<Domain>/{Index,Create,Edit}.php` — not one.

- **`Index`** lists, filters, paginates, and hosts every action that has no form of its own, e.g. `delete`. Those are `wire:click="delete({{ $id }})"` with `wire:confirm`, never a component per row. The method stays thin — authorize, call an Action, `unset` the computed prop, toast:

```php
public function delete(int $id): void
{
    $post = Post::query()->where('user_id', Auth::id())->findOrFail($id);

    try {
        $this->authorize('delete', $post);
    } catch (AuthorizationException) {
        Flux::toast('Sem permissão.', variant: 'danger');
        return;
    }

    app(DeletePost::class)->handle($post);

    unset($this->posts);
    Flux::toast('Removido.');
}
```

- **`Create`** and **`Edit`** own one modal each, and nothing else.
- **Modals by name**: `Flux::modal('<domain>-create')->show()` / `->close()`. Never `public bool $showModal` once the form lives in a child component.
- **One change event per domain**: `Create` and `Edit` dispatch `<domain>::changed` after writing. `Index` listens in an explicit method, never by stacking `#[On]` on the computed property:

```php
#[On('transaction::changed')]
public function refreshList(): void
{
    unset($this->transactions);
}
```

- **Opening a modal is a broadcast**: the view dispatches `$dispatch('transaction::edit', { id: 12 })`; `Edit` listens with `#[On]`. Never `dispatchTo('transactions.edit', …)` — that ties the parent view to the child's registered name and breaks silently when it moves.
- **Filters go in `#[Url] public array $filters`**, with one shared `updated()` calling `resetPage()`. Not one public property per filter.
- **`Edit::onShow()` scopes by owner** before filling the form — `onShow()` is the component's own method wired to the `transaction::edit` event, and it opens the modal. It fetches with `Post::query()->where('user_id', Auth::id())->find($id)`; authorizing only on save leaks the record into the modal.
- **Skip the split** when the `Index` carries no state the form ignores — no pagination, no filter, no long table. `app/Livewire/Categories/` stays a single component for that reason. Everything else on this page still applies to it: ruleset, DTO, snake_case, authorization. Split it when it gains its first paginated listing or filter.

## Naming across the wire

Keys that cross a boundary — wire payloads, AI tool arguments, validated arrays, JSON — are `snake_case`. Internal class properties keep PHP style (`TransactionData::$accountId` is camel; `$data['account_id']` is not). A mixed boundary already cost a silent write failure between the assistant's approval form and the tool contract.

**General**

- Component = state + wiring only: validate/authorize, call an Action, emit events, redirect. No `Http::`, no long Eloquent chains, no transactions.
- Authorize in every action method, never trust the view for it. Catch `AuthorizationException` and toast — do not let it escape as a 403 from a click.
- Handle only expected, user-actionable exceptions with a toast (`AuthorizationException`, `ValidationException`, and `ModelNotFoundException` from a tampered id). Let anything unexpected — DB failures, errors inside an Action — propagate to the global handler; swallowing it behind a toast hides the bug and loses the stack trace.
- Tests mirror the components: `tests/Feature/Livewire/<Domain>/{Index,Create,Edit}Test.php`. `Index` covers listing, each filter branch, `resetPage`, the `<domain>::<operation>` refresh and the no-form actions. Refactoring a component without moving its tests leaves them exercising a class that no longer exists.
