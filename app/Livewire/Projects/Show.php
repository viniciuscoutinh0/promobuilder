<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Livewire\Concerns\AuthorizesProject;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A project's page: the header and the chat on one side, the canvas on the other. Each panel is
 * its own component; they talk through the project channel and the generation-queued event.
 */
final class Show extends Component
{
    use AuthorizesProject;

    #[Locked]
    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);

        $this->project = $project;
    }

    public function render(): View
    {
        return view('livewire.projects.show')->title($this->project->name)
            ->layoutData(['compactSidebar' => true]);
    }
}
