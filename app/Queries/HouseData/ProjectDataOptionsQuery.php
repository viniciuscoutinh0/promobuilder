<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Data\HouseData\DataSourceOptionData;
use App\Enums\GrantableKind;
use App\Enums\SourceAccess;
use App\Models\Project;
use App\Models\User;

/**
 * The active sources split as the project's "Dados da empresa" shows them (ADR 0020): what the project
 * can read now, free ones it can add, and restricted ones the owner can ask for.
 */
final readonly class ProjectDataOptionsQuery
{
    /**
     * Without a project (the new project screen), "available" is what any project of the owner gets:
     * open sources and the owner's approvals.
     *
     * @return array{available: list<DataSourceOptionData>, free: list<DataSourceOptionData>, restricted: list<DataSourceOptionData>}
     */
    public function handle(User $owner, ?Project $project = null): array
    {
        // An unsaved project of the owner: approvals match by owner, and no project use matches.
        $project ??= new Project(['owner_id' => $owner->id]);
        $options = ['available' => [], 'free' => [], 'restricted' => []];

        foreach (GrantableKind::cases() as $kind) {
            $model = $kind->modelClass();
            $usable = $model::query()->usableBy($project)->pluck('id')->flip();
            $statuses = $owner->dataGrants()->where('grantable_type', $kind->value)->pluck('status', 'grantable_id');
            $added = $project->exists ? $project->dataSources()->where('grantable_type', $kind->value)->pluck('grantable_id')->flip() : collect();

            // Runs on every render of the chat (its + menu): only the columns the lists show, never the SQL.
            // shortcut: no cap on the number of sources, fine for the dozens an admin curates; cap or lazy-load the menu past that.
            $columns = ['id', 'db_connection_id', 'name', 'label', 'description', 'is_active', 'is_restricted', 'is_global', $kind === GrantableKind::Dataset ? 'columns' : 'parameters'];

            foreach ($model::query()->available()->orderBy('label')->get($columns) as $source) {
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
