<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * Panels of one project ($this->project). Livewire updates skip mount() and the route middleware,
 * so every later request checks access again; actions check their own ability and toast a refusal.
 */
trait AuthorizesProject
{
    public function hydrateAuthorizesProject(): void
    {
        $this->authorize('view', $this->project);
    }

    /**
     * Whether the page offers editing; actions still check through allowed('update').
     */
    #[Computed]
    public function canEdit(): bool
    {
        return Auth::user()->can('update', $this->project);
    }

    private function allowed(string $ability, string $deniedMessage = 'Você só pode visualizar este projeto.'): bool
    {
        try {
            $this->authorize($ability, $this->project);
        } catch (AuthorizationException) {
            Flux::toast($deniedMessage, variant: 'danger');

            return false;
        }

        return true;
    }
}
