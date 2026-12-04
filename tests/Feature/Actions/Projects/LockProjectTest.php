<?php

declare(strict_types=1);

use App\Actions\Projects\LockProject;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

it('returns the project as stored now, not as the caller last read it', function (): void {
    $project = Project::factory()->create(['name' => 'Antes']);
    Project::query()->whereKey($project->id)->update(['name' => 'Depois']);

    $locked = DB::transaction(fn (): Project => app(LockProject::class)->handle($project));

    expect($locked->name)->toBe('Depois')
        ->and($project->name)->toBe('Antes');
});
