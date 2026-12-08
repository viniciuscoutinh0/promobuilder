<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Apps\Roles\AssignAppRole;
use App\Actions\Apps\Roles\RevokeAppRole;
use App\Data\Apps\AppManifestData;
use App\Data\Apps\AppRoleHolderData;
use App\Data\Apps\AppRoleScopeData;
use App\Enums\AppEnvironment;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\AppRoleAssignment;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Queries\Apps\AppRolesQuery;
use App\Rules\CompanyEmail;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Mais → Papéis: the owner sees and changes who holds the app's roles in each environment, even
 * when the app's own permissions screen is broken (ADR 0013).
 */
final class Roles extends Component
{
    use AuthorizesProject;

    #[Locked]
    public Project $project;

    public string $environment = 'preview';

    public string $role = '';

    /** "email" or "group". */
    public string $holder = 'email';

    public string $email = '';

    public ?int $groupId = null;

    /** Optional scope of the assignment: one key and its value ("setor" = "Compras"). */
    public string $scopeKey = '';

    public string $scopeValue = '';

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->authorize('manageAppRoles', $project);
    }

    public function updatedEnvironment(): void
    {
        $this->environment = $this->selectedEnvironment()->value;
        $this->reset('role');
        $this->resetErrorBag();
        unset($this->servedVersion, $this->manifest, $this->roles, $this->inactive);
    }

    /**
     * The version the environment serves: the newest build in the preview, the published one in production.
     */
    #[Computed]
    public function servedVersion(): ?Version
    {
        return $this->selectedEnvironment()->host()->servedVersion($this->project)->first(['versions.id', 'versions.app_config']);
    }

    #[Computed]
    public function manifest(): AppManifestData
    {
        return $this->servedVersion?->manifest() ?? AppManifestData::fromArray(null);
    }

    /**
     * @return list<array{name: string, description: string, holders: list<array{email: ?string, groupId: ?int, groupName: ?string, owner: bool, canOpen: bool}>}>
     */
    #[Computed]
    public function roles(): array
    {
        return app(AppRolesQuery::class)->holders($this->project, $this->selectedEnvironment(), $this->manifest);
    }

    /**
     * @return Collection<int, AppRoleAssignment>
     */
    #[Computed]
    public function inactive(): Collection
    {
        return app(AppRolesQuery::class)->inactive($this->project, $this->selectedEnvironment(), $this->manifest);
    }

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return Group::query()->orderBy('name')->get(['id', 'name']);
    }

    public function assign(AssignAppRole $assign): void
    {
        if (! $this->allowed('manageAppRoles', 'Só o dono do projeto muda os papéis aqui.')) {
            return;
        }

        $this->validate([
            'role' => ['required', 'string'],
            'holder' => ['required', 'in:email,group'],
            'email' => ['required_if:holder,email', 'nullable', 'string', 'max:255'],
            'groupId' => ['required_if:holder,group', 'nullable', 'integer'],
            'scopeKey' => ['required_with:scopeValue', 'nullable', 'string', 'regex:/^[a-z][a-z0-9_]{0,62}$/'],
            'scopeValue' => ['required_with:scopeKey', 'nullable', 'string', 'max:'.AppRoleScopeData::MAX_VALUE],
        ], attributes: ['role' => 'papel', 'email' => 'e-mail', 'groupId' => 'grupo', 'scopeKey' => 'campo', 'scopeValue' => 'valor']);

        $holder = $this->holder === 'group' ? AppRoleHolderData::group((int) $this->groupId) : AppRoleHolderData::email($this->email);

        $scope = $this->scopeKey === '' ? null : AppRoleScopeData::fromInput([$this->scopeKey => $this->scopeValue]);

        try {
            $assign->handle($this->project, $this->selectedEnvironment(), $this->manifest, $this->owner(), $this->role, $holder, $scope);
        } catch (ValidationException $exception) {
            // The action speaks to the app's code; here the owner reads it.
            throw ValidationException::withMessages(array_map(fn (string $field): string => match ($field) {
                'email' => 'Só e-mails de '.implode(', ', CompanyEmail::domains()).'.',
                'groupId' => 'Esse grupo não existe mais.',
                default => 'A versão de '.$this->selectedEnvironment()->label().' não declara esse papel.',
            }, array_combine(array_keys($exception->errors()), array_keys($exception->errors()))));
        }

        $this->reset('email', 'groupId', 'scopeKey', 'scopeValue');
        unset($this->roles);
        Flux::toast('Papel atribuído.', variant: 'success');
    }

    /**
     * @param  array<string, string>|null  $scope
     */
    public function revoke(string $role, ?string $email, ?int $groupId, ?array $scope, RevokeAppRole $revoke): void
    {
        if (! $this->allowed('manageAppRoles', 'Só o dono do projeto muda os papéis aqui.')) {
            return;
        }

        $holder = $groupId !== null ? AppRoleHolderData::group($groupId) : AppRoleHolderData::email((string) $email);
        $revoke->handle($this->project, $this->selectedEnvironment(), $this->manifest, $this->owner(), $role, $holder, AppRoleScopeData::fromInput($scope));

        unset($this->roles, $this->inactive);
        Flux::toast('Papel retirado.');
    }

    public function render(): View
    {
        return view('livewire.projects.roles', ['environments' => AppEnvironment::cases()]);
    }

    public function selectedEnvironment(): AppEnvironment
    {
        return AppEnvironment::tryFrom($this->environment) ?? AppEnvironment::Preview;
    }

    private function owner(): User
    {
        /** @var User */
        return Auth::user();
    }
}
