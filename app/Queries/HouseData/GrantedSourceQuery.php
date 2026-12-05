<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Enums\GrantableKind;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;

final readonly class GrantedSourceQuery
{
    public function handle(Project $project, GrantableKind $kind, string $name): Dataset|NamedQuery|null
    {
        return $kind->modelClass()::query()->with('connection')->where('name', $name)->usableBy($project)->first();
    }
}
