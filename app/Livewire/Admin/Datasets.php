<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Admin\HouseData\SaveDataset;
use App\Enums\ColumnType;
use App\Exceptions\HouseData\HouseDatabaseBusy;
use App\Exceptions\HouseData\HouseDatabaseUnavailable;
use App\Exceptions\HouseData\InvalidDataset;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Forms\DatasetForm;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Services\HouseData\HouseDatabase;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tables and views exposed to apps, with the chosen columns.
 */
#[Title('Datasets')]
final class Datasets extends Component
{
    use AuthorizesAdmin;

    public DatasetForm $form;

    /**
     * @return Collection<int, Dataset>
     */
    #[Computed]
    public function datasets(): Collection
    {
        return Dataset::query()->with('connection:id,name')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, DbConnection>
     */
    #[Computed]
    public function connections(): Collection
    {
        return DbConnection::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function sources(): array
    {
        $connection = $this->selectedConnection();

        return $connection === null ? [] : $this->ask(fn (HouseDatabase $database): array => $database->sources($connection)) ?? [];
    }

    /**
     * @return array<string, ColumnType>
     */
    #[Computed]
    public function sourceColumns(): array
    {
        $connection = $this->selectedConnection();

        if ($connection === null || ! in_array($this->form->source, $this->sources, true)) {
            return [];
        }

        return $this->ask(fn (HouseDatabase $database): array => $database->columns($connection, $this->form->source)) ?? [];
    }

    public function updatedFormDbConnectionId(): void
    {
        $this->form->source = '';
        $this->form->columns = [];
        // Touch the list now, so a connection failure shows right away.
        unset($this->sources);
        $this->sources();
    }

    public function updatedFormSource(): void
    {
        $this->form->columns = array_keys($this->sourceColumns());
    }

    public function create(): void
    {
        if (! $this->allowed()) {
            return;
        }

        $this->form->reset();
        $this->resetValidation();
        Flux::modal('dataset-form')->show();
    }

    public function edit(int $id): void
    {
        if (! $this->allowed()) {
            return;
        }

        $this->resetValidation();
        $this->form->fillFrom(Dataset::query()->findOrFail($id));
        Flux::modal('dataset-form')->show();
    }

    public function save(SaveDataset $save): void
    {
        if (! $this->allowed()) {
            return;
        }

        $data = $this->form->toData();
        $dataset = $this->form->datasetId === null ? null : Dataset::query()->findOrFail($this->form->datasetId);

        try {
            $save->handle($dataset, $data);
        } catch (InvalidDataset $exception) {
            $this->addError('form.columns', $exception->source !== null
                ? "A tabela ou view \"{$exception->source}\" não existe nessa conexão."
                : 'Colunas inexistentes: '.implode(', ', $exception->columns).'.');

            return;
        } catch (HouseDatabaseUnavailable|HouseDatabaseBusy $exception) {
            report($exception);
            $this->addError('form.db_connection_id', 'Não foi possível consultar o banco dessa conexão.');

            return;
        }

        $this->form->reset();
        unset($this->datasets);
        Flux::modal('dataset-form')->close();
        Flux::toast('Dataset salvo.');
    }

    public function render(): View
    {
        return view('livewire.admin.datasets');
    }

    private function selectedConnection(): ?DbConnection
    {
        return $this->form->db_connection_id === null ? null : DbConnection::query()->find($this->form->db_connection_id);
    }

    /**
     * @template T
     *
     * @param  callable(HouseDatabase): T  $callback
     * @return T|null
     */
    private function ask(callable $callback): mixed
    {
        try {
            return $callback(app(HouseDatabase::class));
        } catch (HouseDatabaseUnavailable|HouseDatabaseBusy $exception) {
            report($exception);
            $this->addError('form.db_connection_id', 'Não foi possível consultar o banco dessa conexão.');

            return null;
        }
    }
}
