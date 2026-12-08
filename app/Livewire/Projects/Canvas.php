<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Auth\IssueHostCode;
use App\Data\Projects\VersionUpdateData;
use App\Enums\BuildStatus;
use App\Enums\HostKind;
use App\Enums\ProjectSection;
use App\Events\VersionUpdated;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

final class Canvas extends Component
{
    use AuthorizesProject;

    #[Locked]
    public Project $project;

    /**
     * Preview entry URL, issued once: re-issuing per render would reload the iframe.
     */
    #[Locked]
    public string $previewEntryUrl = '';

    /**
     * Origin of the preview host as browsers serialize it, for postMessage checks and page addresses.
     */
    #[Locked]
    public string $previewOrigin = '';

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->previewOrigin = HostKind::Preview->origin($project);
        $this->previewEntryUrl = HostKind::Preview->entryUrl($project, app(IssueHostCode::class)->handle(HostKind::Preview, $project, Auth::user()));
    }

    #[Computed]
    public function canSeeData(): bool
    {
        return Auth::user()->appDataEnvironments($this->project) !== [];
    }

    /**
     * Sections of the Mais panel this person sees, in order.
     *
     * @return list<ProjectSection>
     */
    #[Computed]
    public function sections(): array
    {
        return array_values(array_filter(
            ProjectSection::cases(),
            fn (ProjectSection $section): bool => $section !== ProjectSection::Database || $this->canSeeData,
        ));
    }

    /**
     * Whether any version ever built: until then the preview holds a skeleton.
     */
    #[Computed]
    public function hasBuiltPreview(): bool
    {
        return $this->project->latestBuiltVersion()->exists();
    }

    #[Computed]
    public function isBuilding(): bool
    {
        $current = $this->project->currentVersion()->first();

        return $current !== null && ! $current->build_status->isFinal();
    }

    /**
     * @param  array{version_id: int, number: int, build_status: string}  $payload
     */
    #[On(VersionUpdated::ON)]
    public function onVersionUpdated(array $payload): void
    {
        $this->project->refresh();
        unset($this->hasBuiltPreview, $this->isBuilding);

        if (VersionUpdateData::fromPayload($payload)->buildStatus === BuildStatus::Succeeded) {
            $this->dispatch('preview-reload');
        }
    }

    public function render(): View
    {
        return view('livewire.projects.canvas');
    }
}
