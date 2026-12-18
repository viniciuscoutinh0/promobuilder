<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Enums\GrantableKind;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;

final readonly class GrantedSourceQuery
{
    /**
     * @param  bool  $signedIn  False for an anonymous visitor of a public app (ADR 0024), who reads only
     *                          sources that need no approval.
     */
    public function handle(Project $project, GrantableKind $kind, string $name, bool $signedIn = true): Dataset|NamedQuery|null
    {
        return $kind->modelClass()::query()->with('connection')->where('name', $name)->usableBy($project)
            ->when(! $signedIn, fn ($query) => $query->where('is_restricted', false))
            ->first();
    }
}
