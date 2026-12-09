<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Decks\ResendDeckDelivery;
use App\Enums\DeckExportFormat;
use App\Enums\DeckFrequency;
use App\Exceptions\Decks\DeliveryInFlight;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\DeckSchedule;
use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use App\Queries\Decks\DeckAudienceQuery;
use App\Services\Decks\DeckScheduleClock;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Mais → Agendamento: the deck sent by email on a fixed frequency, with the access of who saves
 * the schedule, to people who already open the published deck (ADR 0017).
 */
final class Schedules extends Component
{
    use AuthorizesProject;

    #[Locked]
    public Project $project;

    /** The schedule in the form; null when creating one. */
    #[Locked]
    public ?int $editingId = null;

    public string $frequency = 'weekly';

    public int $weekday = 1;

    public int $monthDay = 1;

    public string $time = '08:00';

    /** @var list<int> */
    public array $userIds = [];

    /** @var list<int> */
    public array $groupIds = [];

    /** @var list<string> */
    public array $formats = ['pptx', 'pdf'];

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->authorize('manageDeckSchedules', $project);
    }

    /**
     * @return Collection<int, DeckSchedule>
     */
    #[Computed]
    public function schedules(): Collection
    {
        return $this->project->deckSchedules()
            ->with(['owner:id,name', 'users:id,name', 'groups:id,name', 'deliveries' => fn ($query) => $query->latest('id')->limit(10)])
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function published(): bool
    {
        return $this->project->published_version_id !== null;
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function audienceUsers(): Collection
    {
        return app(DeckAudienceQuery::class)->users($this->project)->orderBy('name')->get(['id', 'name', 'email']);
    }

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function audienceGroups(): Collection
    {
        return app(DeckAudienceQuery::class)->groups($this->project)->orderBy('name')->get(['id', 'name']);
    }

    public function create(): void
    {
        $this->reset('editingId', 'frequency', 'weekday', 'monthDay', 'time', 'userIds', 'groupIds', 'formats');
        $this->resetErrorBag();
        Flux::modal('deck-schedule')->show();
    }

    public function edit(int $id): void
    {
        $schedule = $this->project->deckSchedules()->with('users:id', 'groups:id')->findOrFail($id);

        $this->editingId = $schedule->id;
        $this->frequency = $schedule->frequency->value;
        $this->weekday = $schedule->weekday ?? 1;
        $this->monthDay = $schedule->month_day ?? 1;
        $this->time = $schedule->time;
        $this->userIds = $schedule->users->modelKeys();
        $this->groupIds = $schedule->groups->modelKeys();
        $this->formats = $schedule->formats;
        $this->resetErrorBag();
        Flux::modal('deck-schedule')->show();
    }

    public function save(DeckScheduleClock $clock): void
    {
        if (! $this->allowed('manageDeckSchedules')) {
            return;
        }

        $audience = app(DeckAudienceQuery::class);
        $data = $this->validate([
            'frequency' => ['required', Rule::enum(DeckFrequency::class)],
            'weekday' => ['required_if:frequency,weekly', 'integer', 'between:1,7'],
            'monthDay' => ['required_if:frequency,monthly', 'integer', 'between:1,28'],
            'time' => ['required', 'date_format:H:i'],
            'userIds' => ['array', 'required_without:groupIds'],
            'userIds.*' => ['integer', Rule::in($audience->users($this->project)->pluck('id')->all())],
            'groupIds' => ['array'],
            'groupIds.*' => ['integer', Rule::in($audience->groups($this->project)->pluck('id')->all())],
            'formats' => ['required', 'array', 'min:1'],
            'formats.*' => [Rule::enum(DeckExportFormat::class)],
        ], [
            'userIds.required_without' => 'Escolha pelo menos uma pessoa ou um grupo.',
            'userIds.*.in' => 'Essa pessoa não abre o deck publicado. Dê acesso a ela na publicação primeiro.',
            'groupIds.*.in' => 'Esse grupo não abre o deck publicado. Dê acesso a ele na publicação primeiro.',
            'formats.required' => 'Escolha .pptx, PDF ou os dois.',
        ]);

        $frequency = DeckFrequency::from($data['frequency']);
        $weekday = $frequency === DeckFrequency::Weekly ? (int) $data['weekday'] : null;
        $monthDay = $frequency === DeckFrequency::Monthly ? (int) $data['monthDay'] : null;

        DB::transaction(function () use ($data, $frequency, $weekday, $monthDay, $clock): void {
            $schedule = $this->editingId === null ? new DeckSchedule(['project_id' => $this->project->id]) : $this->project->deckSchedules()->findOrFail($this->editingId);

            $schedule->fill([
                // Whoever saves answers for what is sent: it runs with their access (ADR 0017).
                'owner_id' => Auth::id(),
                'frequency' => $frequency,
                'weekday' => $weekday,
                'month_day' => $monthDay,
                'time' => $data['time'],
                'formats' => array_values(array_unique($data['formats'])),
                'next_run_at' => $clock->next($frequency, $data['time'], $weekday, $monthDay, now()->toImmutable()),
            ])->save();

            $schedule->users()->sync($data['userIds'] ?? []);
            $schedule->groups()->sync($data['groupIds'] ?? []);
        });

        unset($this->schedules);
        Flux::modal('deck-schedule')->close();
        Flux::toast('Agendamento salvo.', variant: 'success');
    }

    public function delete(int $id): void
    {
        if (! $this->allowed('manageDeckSchedules')) {
            return;
        }

        $this->project->deckSchedules()->whereKey($id)->delete();
        unset($this->schedules);
        Flux::toast('Agendamento excluído.');
    }

    public function resend(int $id, ResendDeckDelivery $resend): void
    {
        if (! $this->allowed('manageDeckSchedules')) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();
        try {
            $resend->handle($this->project->deckSchedules()->findOrFail($id), $user);
        } catch (DeliveryInFlight $exception) {
            Flux::toast($exception->getMessage(), variant: 'warning');

            return;
        }

        unset($this->schedules);
        Flux::toast('Entrega a caminho. Ela aparece no histórico.');
    }

    public function summary(DeckSchedule $schedule): string
    {
        $days = [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'];

        return match ($schedule->frequency) {
            DeckFrequency::Daily => "Todo dia às {$schedule->time}",
            DeckFrequency::Weekly => 'Toda '.($days[$schedule->weekday] ?? '').($schedule->weekday >= 6 ? '' : '-feira')." às {$schedule->time}",
            DeckFrequency::Monthly => "Todo dia {$schedule->month_day} do mês às {$schedule->time}",
        };
    }

    public function render(): View
    {
        return view('livewire.projects.schedules', [
            'frequencies' => DeckFrequency::cases(),
            'weekdays' => [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'],
            'timezone' => DeckScheduleClock::TIMEZONE,
        ]);
    }
}
