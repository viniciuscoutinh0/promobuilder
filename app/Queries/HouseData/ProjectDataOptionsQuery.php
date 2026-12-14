<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Data\HouseData\DataSourceOptionData;
use App\Enums\GrantableKind;
use App\Enums\SourceAccess;
use App\Models\Project;

/**
 * The active sources split as the project's "Dados da empresa" shows them (ADR 0020): what the project
 * can read now, free ones it can add, and restricted ones the owner can ask for.
 */
final readonly class ProjectDataOptionsQuery
{
    /**
     * @return array{available: list<DataSourceOptionData>, free: list<DataSourceOptionData>, restricted: list<DataSourceOptionData>}
     */
    public function handle(Project $project): array
    {
        $options = ['available' => [], 'free' => [], 'restricted' => []];

        foreach (GrantableKind::cases() as $kind) {
            $model = $kind->modelClass();
            $usable = $model::query()->usableBy($project)->pluck('id')->flip();
            $statuses = $project->owner->dataGrants()->where('grantable_type', $kind->value)->pluck('status', 'grantable_id');
            $added = $project->dataSources()->where('grantable_type', $kind->value)->pluck('grantable_id')->flip();

            foreach ($model::query()->available()->orderBy('label')->get() as $source) {
                $options[match (true) {
                    $usable->has($source->id) => 'available',
                    $source->access() === SourceAccess::Free => 'free',
                    default => 'restricted',
                }][] = new DataSourceOptionData(
                    kind: $kind,
                    source: $source,
                    status: $usable->has($source->id) ? null : $statuses->get($source->id),
                    removable: $added->has($source->id),
                );
            }
        }

        return $options;
    }
}
