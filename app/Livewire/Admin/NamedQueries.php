<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Admin\HouseData\SaveNamedQuery;
use App\Enums\ColumnType;
use App\Exceptions\HouseData\InvalidNamedQuery;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Forms\NamedQueryForm;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Services\HouseData\ReadOnlySql;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * SQL written by admins for reports and aggregations, called by apps by name.
 */
#[Title('Queries')]
final class NamedQueries extends Component
{
    use AuthorizesAdmin;

    public NamedQueryForm $form;

    /**
     * @return Collection<int, NamedQuery>
     */
    #[Computed]
    public function queries(): Collection
    {
        return NamedQuery::query()->with('connection:id,name')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, DbConnection>
     */
    #[Computed]
    public function connections(): Collection
    {
        return DbConnection::query()->orderBy('name')->get(['id', 'name']);
    }

    public function create(): void
    {
        if (! $this->allowed()) {
            return;
        }

        $this->form->reset();
        $this->resetValidation();
        Flux::modal('query-form')->show();
    }

    public function edit(int $id): void
    {
        if (! $this->allowed()) {
            return;
        }

        $this->resetValidation();
        $this->form->fillFrom(NamedQuery::query()->findOrFail($id));
        Flux::modal('query-form')->show();
    }

    /**
     * One parameter per :placeholder in the SQL, keeping what was already filled for known names.
     */
    public function detectParameters(ReadOnlySql $sql): void
    {
        $known = array_column($this->form->parameters, null, 'name');

        $this->form->parameters = array_map(
            fn (string $name): array => $known[$name] ?? ['name' => $name, 'type' => ColumnType::String->value, 'required' => true],
            $sql->placeholders($this->form->sql),
        );
    }

    public function save(SaveNamedQuery $save): void
    {
        if (! $this->allowed()) {
            return;
        }

        $data = $this->form->toData();
        $query = $this->form->queryId === null ? null : NamedQuery::query()->findOrFail($this->form->queryId);

        try {
            $save->handle($query, $data);
        } catch (InvalidNamedQuery $exception) {
            $this->addError('form.sql', $this->problem($exception));

            return;
        }

        $this->form->reset();
        unset($this->queries);
        Flux::modal('query-form')->close();
        Flux::toast('Query salva.');
    }

    public function render(): View
    {
        return view('livewire.admin.named-queries', ['types' => ColumnType::cases()]);
    }

    private function problem(InvalidNamedQuery $exception): string
    {
        if ($exception->violation !== null) {
            return 'A query precisa ser uma única leitura (SELECT ou WITH): '.$exception->violation->label($exception->keyword).'.';
        }

        $parts = [];

        if ($exception->missing !== []) {
            $parts[] = 'parâmetros sem cadastro: '.implode(', ', $exception->missing);
        }

        if ($exception->unused !== []) {
            $parts[] = 'parâmetros não usados no SQL: '.implode(', ', $exception->unused);
        }

        return ucfirst(implode('; ', $parts)).'.';
    }
}
