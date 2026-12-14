<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\Data\RequestDataAccess;
use App\Enums\GrantableKind;
use App\Enums\GrantStatus;
use App\Exceptions\HouseData\DataSourceAccessMismatch;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The "Pedir acesso" modal, opened from "Dados da empresa" and from the composers' "+" menu. The
 * request belongs to the signed-in person, so it works before a project exists (ADR 0020). No project
 * check: a person asking for themselves never changes what someone else's project reads.
 */
final class DataRequest extends Component
{
    /** Sent after a request, so the lists that show its status refresh. */
    public const string CHANGED = 'company-data-changed';

    #[Locked]
    public ?string $type = null;

    #[Locked]
    public ?int $sourceId = null;

    #[Validate('required|string|min:5|max:1000')]
    public string $reason = '';

    #[On('request-data-access')]
    public function open(string $type, int $id): void
    {
        $this->type = GrantableKind::tryFrom($type)?->value;
        $this->sourceId = $id;
        $this->reason = '';
        $this->resetValidation();
        Flux::modal('data-request')->show();
    }

    public function request(RequestDataAccess $requestAccess): void
    {
        $this->validate();

        $source = $this->source();

        if ($source === null) {
            Flux::toast('Esse dado não existe mais.', variant: 'danger');

            return;
        }

        /** @var User $user */
        $user = Auth::user();

        try {
            $grant = $requestAccess->handle($user, $source, $this->reason);
        } catch (DataSourceUnavailable|DataSourceAccessMismatch) {
            Flux::toast('Esse dado não pode ser pedido agora.', variant: 'danger');

            return;
        }

        $this->reset('reason', 'type', 'sourceId');
        Flux::modal('data-request')->close();
        Flux::toast($grant->status === GrantStatus::Approved ? 'Esse dado já está liberado.' : 'Pedido enviado ao admin.');
        $this->dispatch(self::CHANGED);
    }

    public function render(): View
    {
        return view('livewire.projects.data-request', ['source' => $this->source()]);
    }

    private function source(): Dataset|NamedQuery|null
    {
        return $this->type === null ? null : GrantableKind::from($this->type)->modelClass()::query()->find($this->sourceId);
    }
}
