<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Admin\HouseData\DecideDataGrant;
use App\Enums\GrantStatus;
use App\Exceptions\Admin\ActorIsNotAdmin;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\ProjectDataGrant;
use App\Models\User;
use App\Queries\Admin\DataGrantsForAdminQuery;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Projects asking to read datasets or run named queries.
 */
#[Title('Acessos a dados')]
final class DataGrants extends Component
{
    use AuthorizesAdmin;
    use WithPagination;

    /** @var array{status: string} */
    #[Url]
    public array $filters = ['status' => 'pending'];

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, ProjectDataGrant>
     */
    #[Computed]
    public function grants(): LengthAwarePaginator
    {
        return app(DataGrantsForAdminQuery::class)->handle($this->status());
    }

    public function approve(int $id, DecideDataGrant $decide): void
    {
        $this->decide($id, true, $decide);
    }

    public function reject(int $id, DecideDataGrant $decide): void
    {
        $this->decide($id, false, $decide);
    }

    public function render(): View
    {
        return view('livewire.admin.data-grants', ['statuses' => GrantStatus::cases(), 'status' => $this->status()]);
    }

    private function status(): GrantStatus
    {
        return GrantStatus::tryFrom($this->filters['status'] ?? '') ?? GrantStatus::Pending;
    }

    private function decide(int $id, bool $approve, DecideDataGrant $decide): void
    {
        if (! $this->allowed()) {
            return;
        }

        /** @var User $admin */
        $admin = auth()->user();

        $grant = ProjectDataGrant::query()->find($id);

        if ($grant === null) {
            Flux::toast('Esse pedido não existe mais.', variant: 'danger');

            return;
        }

        try {
            $decide->handle($grant, $admin, $approve);
        } catch (ActorIsNotAdmin) {
            Flux::toast('Sem permissão.', variant: 'danger');

            return;
        }

        unset($this->grants);
        Flux::toast($approve ? 'Acesso aprovado.' : 'Pedido recusado.');
    }
}
