<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Actions\Versions\RecordVersion;
use App\Enums\ProjectKind;
use App\Enums\VersionSource;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Str;

final readonly class CreateProject
{
    public function __construct(
        private ProjectWorkspace $workspace,
        private RecordVersion $recordVersion,
    ) {}

    private const int MAX_SLUG_BASE = 50;

    public function handle(User $owner, string $name, ProjectKind $kind, ?Project $sourceApp = null): Project
    {
        $project = Project::query()->create([
            'public_id' => Str::lower((string) Str::ulid()),
            'owner_id' => $owner->id,
            'name' => $name,
            'slug' => $this->uniqueSlug($name),
            'kind' => $kind,
            'source_app_id' => $sourceApp?->id,
            'template_version' => Project::CHECKED_TEMPLATE_VERSION,
        ]);

        $sha = $this->workspace->initialize($project);

        $this->recordVersion->handle($project, $sha, VersionSource::Template, VersionSource::Template->label(), $owner);

        return $project->refresh();
    }

    private function uniqueSlug(string $name): string
    {
        // The slug is the published app's subdomain: DNS labels stop at 63 characters.
        $base = rtrim(Str::substr(Str::slug($name), 0, self::MAX_SLUG_BASE), '-') ?: 'projeto';
        $slug = $base;

        for ($suffix = 2; Project::withTrashed()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}
