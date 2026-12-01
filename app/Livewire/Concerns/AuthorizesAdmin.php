<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Admin-only components: Livewire updates skip the route middleware, so every request is checked.
 */
trait AuthorizesAdmin
{
    public function bootAuthorizesAdmin(): void
    {
        $this->authorize('admin');
    }

    private function allowed(): bool
    {
        try {
            $this->authorize('admin');
        } catch (AuthorizationException) {
            Flux::toast('Sem permissão.', variant: 'danger');

            return false;
        }

        return true;
    }
}
