<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Admin\HouseData\SaveDbConnection;
use App\Enums\DbDriver;
use App\Exceptions\HouseData\HouseDatabaseUnavailable;
use App\Exceptions\HouseData\HouseDatabaseWritable;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Forms\ConnectionForm;
use App\Models\DbConnection;
use App\Services\HouseData\HouseDatabase;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * House databases. Single component: a short list without filters (see the Livewire rule).
 */
#[Title('Conexões')]
final class Connections extends Component
{
    use AuthorizesAdmin;

    public ConnectionForm $form;

    /**
     * @return Collection<int, DbConnection>
     */
    #[Computed]
    public function connections(): Collection
    {
        return DbConnection::query()->withCount(['datasets', 'namedQueries'])->orderBy('name')->get();
    }

    public function create(): void
    {
        if (! $this->allowed()) {
            return;
        }

        $this->form->reset();
        $this->resetValidation();
        Flux::modal('connection-form')->show();
    }

    public function edit(int $id): void
    {
        if (! $this->allowed()) {
            return;
        }

        $this->resetValidation();
        $this->form->fillFrom(DbConnection::query()->findOrFail($id));
        Flux::modal('connection-form')->show();
    }

    public function save(SaveDbConnection $save): void
    {
        if (! $this->allowed()) {
            return;
        }

        $connection = $this->form->connectionId === null ? null : DbConnection::query()->findOrFail($this->form->connectionId);

        try {
            $data = $this->form->toData();
        } finally {
            // Not echoed back in the component snapshot: a failed save asks for it again.
            $this->form->password = '';
        }

        $save->handle($connection, $data);

        $this->form->reset();
        unset($this->connections);
        Flux::modal('connection-form')->close();
        Flux::toast('Conexão salva.');
    }

    public function test(int $id, HouseDatabase $database): void
    {
        if (! $this->allowed()) {
            return;
        }

        $connection = DbConnection::query()->findOrFail($id);

        try {
            $database->test($connection);
        } catch (HouseDatabaseUnavailable $exception) {
            report($exception);
            Flux::toast('Não foi possível conectar. Veja o log para os detalhes.', heading: $connection->name, variant: 'danger');

            return;
        } catch (HouseDatabaseWritable $exception) {
            Flux::toast('O login dessa conexão tem permissões de escrita: '.implode(', ', $exception->permissions).'. Use um login somente leitura.', heading: $connection->name, variant: 'warning', duration: 15000);

            return;
        }

        Flux::toast('Conexão funcionando.', heading: $connection->name, variant: 'success');
    }

    public function render(): View
    {
        return view('livewire.admin.connections', ['drivers' => DbDriver::available()]);
    }
}
