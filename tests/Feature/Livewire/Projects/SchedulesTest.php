<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Enums\AppAccess;
use App\Enums\DeckDeliveryStatus;
use App\Enums\DeckFrequency;
use App\Jobs\DeliverDeckJob;
use App\Livewire\Projects\Schedules;
use App\Models\DeckSchedule;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

function deckToSchedule(): Project
{
    $project = Project::factory()->deck()->create(['app_access' => AppAccess::Restricted]);
    app(PublishVersion::class)->handle(Version::factory()->for($project)->create(), $project->owner);

    return $project->refresh();
}

it('opens only for the owner and editors of the deck', function (): void {
    $project = deckToSchedule();
    $editor = ProjectMember::factory()->for($project)->create()->user;
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($project->owner)->test(Schedules::class, ['project' => $project])->assertOk()->assertSee('Todos recebem os dados como você os vê');
    Livewire::actingAs($editor)->test(Schedules::class, ['project' => $project])->assertOk();
    Livewire::actingAs($viewer)->test(Schedules::class, ['project' => $project])->assertForbidden();
});

it('schedules a weekly delivery to people and groups who open the deck, run with the access of who saves it', function (): void {
    $this->travelTo('2026-12-09 12:00:00');
    $project = deckToSchedule();
    $ana = User::factory()->create();
    $group = Group::factory()->create();
    $project->appUsers()->attach($ana);
    $project->appGroups()->attach($group);
    $editor = ProjectMember::factory()->for($project)->create()->user;

    Livewire::actingAs($editor)->test(Schedules::class, ['project' => $project])
        ->call('create')
        ->set('frequency', 'weekly')
        ->set('weekday', 1)
        ->set('time', '08:00')
        ->set('userIds', [$ana->id])
        ->set('groupIds', [$group->id])
        ->set('formats', ['pdf'])
        ->call('save')
        ->assertHasNoErrors();

    $schedule = DeckSchedule::query()->sole();
    expect($schedule->owner_id)->toBe($editor->id)
        ->and($schedule->frequency)->toBe(DeckFrequency::Weekly)
        ->and($schedule->formats)->toBe(['pdf'])
        ->and($schedule->users->pluck('id')->all())->toBe([$ana->id])
        ->and($schedule->groups->pluck('id')->all())->toBe([$group->id])
        ->and($schedule->next_run_at->toIso8601String())->toBe('2026-12-14T11:00:00+00:00');
});

it('refuses a recipient who does not open the published deck', function (): void {
    $project = deckToSchedule();
    $outsider = User::factory()->create();
    $group = Group::factory()->create();

    Livewire::actingAs($project->owner)->test(Schedules::class, ['project' => $project])
        ->call('create')
        ->set('userIds', [$outsider->id])
        ->set('groupIds', [$group->id])
        ->call('save')
        ->assertHasErrors(['userIds.0', 'groupIds.0']);

    expect(DeckSchedule::query()->count())->toBe(0);
});

it('needs a recipient and a format', function (): void {
    $project = deckToSchedule();

    Livewire::actingAs($project->owner)->test(Schedules::class, ['project' => $project])
        ->call('create')
        ->set('formats', [])
        ->call('save')
        ->assertHasErrors(['userIds', 'formats']);
});

it('sends again by hand and shows the history with why a delivery failed', function (): void {
    Bus::fake([DeliverDeckJob::class]);
    $project = deckToSchedule();
    $schedule = DeckSchedule::factory()->for($project)->create(['owner_id' => $project->owner_id]);
    $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Failed, 'attempts' => 2, 'failure' => 'A apresentação não tem versão publicada.']);

    Livewire::actingAs($project->owner)->test(Schedules::class, ['project' => $project])
        ->assertSee('A apresentação não tem versão publicada.')
        ->call('resend', $schedule->id);

    expect($schedule->deliveries()->count())->toBe(2);
    Bus::assertDispatched(DeliverDeckJob::class);
});

it('deletes a schedule', function (): void {
    $project = deckToSchedule();
    $schedule = DeckSchedule::factory()->for($project)->create(['owner_id' => $project->owner_id]);

    Livewire::actingAs($project->owner)->test(Schedules::class, ['project' => $project])->call('delete', $schedule->id);

    expect(DeckSchedule::query()->count())->toBe(0);
});

it('warns that a deck with no published version delivers nothing', function (): void {
    $project = Project::factory()->deck()->create();

    Livewire::actingAs($project->owner)->test(Schedules::class, ['project' => $project])->assertSee('ainda não foi publicado');
});
