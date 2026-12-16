<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Routines\DisableRoutine;
use App\Actions\Routines\EnableRoutine;
use App\Data\Routines\RoutineData;
use App\Enums\AppEnvironment;
use App\Enums\RoutineRunStatus;
use App\Enums\RoutineTrigger;
use App\Exceptions\Routines\RoutineNotFound;
use App\Jobs\RunRoutineJob;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\AppRoutine;
use App\Models\Project;
use App\Models\RoutineRun;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Mais → Rotinas: the routines the agent wrote, which the owner turns on for the published app
 * and editors try on the preview (ADR 0022).
 */
final class Routines extends Component
{
    use AuthorizesProject;

    public const string ONLY_OWNER = 'Só o dono do projeto liga e desliga as rotinas.';

    private const int RUNS_SHOWN = 20;

    #[Locked]
    public Project $project;

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->authorize('view', $project);
    }

    /**
     * Routines of the newest build, the one the preview runs.
     *
     * @return array<string, RoutineData>
     */
    #[Computed]
    public function routines(): array
    {
        return $this->project->latestBuiltVersion()->first(['versions.id', 'versions.routines'])?->routines() ?? [];
    }

    /**
     * @return array<string, RoutineData>
     */
    #[Computed]
    public function published(): array
    {
        return $this->project->publishedVersion()->first(['versions.id', 'versions.routines'])?->routines() ?? [];
    }

    /**
     * @return Collection<string, AppRoutine>
     */
    #[Computed]
    public function enabled(): Collection
    {
        return $this->project->appRoutines()->get()->keyBy('name');
    }

    /**
     * @return Collection<int, RoutineRun>
     */
    #[Computed]
    public function runs(): Collection
    {
        return $this->project->routineRuns()->with('user:id,name')->latest('id')->limit(self::RUNS_SHOWN)->get();
    }

    #[Computed]
    public function canManage(): bool
    {
        return $this->user()->can('manageRoutines', $this->project);
    }

    #[Computed]
    public function canRun(): bool
    {
        return $this->user()->can('runRoutines', $this->project);
    }

    public function enable(string $name, EnableRoutine $enable): void
    {
        if (! $this->allowed('manageRoutines', self::ONLY_OWNER)) {
            return;
        }

        try {
            $enable->handle($this->project, $name, $this->user());
        } catch (RoutineNotFound) {
            Flux::toast('Publique o app com esta rotina antes de ligá-la.', variant: 'warning');

            return;
        }

        unset($this->enabled);
        Flux::toast('Rotina ligada. Ela roda no app publicado com o seu acesso.', variant: 'success');
    }

    public function disable(string $name, DisableRoutine $disable): void
    {
        if (! $this->allowed('manageRoutines', self::ONLY_OWNER)) {
            return;
        }

        $disable->handle($this->project, $name);
        unset($this->enabled);
        Flux::toast('Rotina desligada.');
    }

    /** A preview run this person queued and has not seen end yet. */
    #[Locked]
    public bool $waitingForRun = false;

    /** The newest run when that one was queued: a newer one of theirs is its result. */
    #[Locked]
    public int $runsBefore = 0;

    public function runNow(string $name): void
    {
        if (! $this->allowed('runRoutines')) {
            return;
        }

        if (! isset($this->routines[$name])) {
            Flux::toast('Esta rotina não está na última versão.', variant: 'warning');

            return;
        }

        $this->runsBefore = (int) $this->project->routineRuns()->max('id');
        $this->waitingForRun = true;
        RunRoutineJob::dispatch($this->project->id, $name, AppEnvironment::Preview, $this->user()->id);
    }

    /**
     * Polled while waiting: tells how the run ended once it is in the history.
     */
    public function checkRun(): void
    {
        if (! $this->waitingForRun) {
            return;
        }

        $run = $this->project->routineRuns()->where('id', '>', $this->runsBefore)->where('user_id', $this->user()->id)
            ->where('trigger', RoutineTrigger::Manual)->latest('id')->first();
        if ($run === null) {
            return;
        }

        $this->waitingForRun = false;
        unset($this->runs);
        match ($run->status) {
            RoutineRunStatus::Succeeded => Flux::toast('Rotina executada no preview. E-mails vão só para você.', variant: 'success'),
            RoutineRunStatus::Skipped => Flux::toast('A leitura não encontrou linhas, então nada foi feito.'),
            RoutineRunStatus::Failed => Flux::toast('A rotina falhou. Veja o motivo no histórico.', variant: 'danger'),
        };
    }

    public function render(): View
    {
        return view('livewire.projects.routines');
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
