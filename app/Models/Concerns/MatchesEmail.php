<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Emails are one address whatever their case: Entra may return Ana@ where someone typed ana@.
 */
trait MatchesEmail
{
    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withEmail(Builder $query, string $email): void
    {
        $query->whereRaw('lower('.$query->qualifyColumn('email').') = ?', [mb_strtolower(trim($email))]);
    }
}
