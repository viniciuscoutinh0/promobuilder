<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Livewire\Concerns\AuthorizesProject;
use App\Livewire\Concerns\ChoosesProjectData;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class DataAccess extends Component
{
    use AuthorizesProject;
    use ChoosesProjectData;

    public const string ONLY_OWNER = 'Só o dono do projeto escolhe os dados do app.';

    /** Name of this Mais section and of the menu items that open it; the agent sends people to it by this name. */
    public const string TITLE = 'Dados da empresa';

    #[Locked]
    public Project $project;

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->authorize('view', $project);
    }

    public function render(): View
    {
        return view('livewire.projects.data-access');
    }
}
