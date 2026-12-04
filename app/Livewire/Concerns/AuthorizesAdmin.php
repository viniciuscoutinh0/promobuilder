<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

/**
 * Admin-only components: Livewire updates skip the route middleware, so every request is checked
 * here, before any action runs; actions need no check of their own.
 */
trait AuthorizesAdmin
{
    public function bootAuthorizesAdmin(): void
    {
        $this->authorize('admin');
    }
}
