<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;

final readonly class GrantedSourceQuery
{
    /**
     * @template T of Dataset|NamedQuery
     *
     * @param  class-string<T>  $type
     * @return T|null
     */
    public function handle(Project $project, string $type, string $name): Dataset|NamedQuery|null
    {
        return $type::query()->with('connection')->where('name', $name)->usableBy($project)->first();
    }
}
