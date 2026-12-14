<?php

declare(strict_types=1);

use App\Enums\GrantStatus;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

it('turns project grants into grants of the owner, keeping the most open state', function (): void {
    $migration = require database_path('migrations/2026_12_14_183750_give_data_sources_access_flags.php');
    $dataset = Dataset::factory()->create();
    $project = Project::factory()->create();
    $sibling = Project::factory()->for($project->owner, 'owner')->create();
    $other = Project::factory()->create();
    $migration->down();
    $row = fn (Project $project, string $status): array => ['project_id' => $project->id, 'grantable_type' => 'dataset', 'grantable_id' => $dataset->id, 'status' => $status];
    DB::table('project_data_grants')->insert([$row($project, 'rejected'), $row($sibling, 'approved'), $row($other, 'pending')]);

    $migration->up();

    expect(DataGrant::query()->orderBy('user_id')->get()->map(fn (DataGrant $grant): array => [$grant->user_id, $grant->status])->all())
        ->toBe([[$project->owner_id, GrantStatus::Approved], [$other->owner_id, GrantStatus::Pending]])
        ->and($dataset->refresh()->is_restricted)->toBeTrue()
        ->and($dataset->is_global)->toBeTrue();
});
