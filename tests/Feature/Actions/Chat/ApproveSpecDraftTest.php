<?php

declare(strict_types=1);

use App\Actions\Chat\ApproveSpecDraft;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Chat\SpecDraftNotPending;
use App\Jobs\BuildVersionJob;
use App\Models\Message;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('promobuilder.workspaces_path', $this->path = sys_get_temp_dir().'/promobuilder-tests-'.uniqid());
    Queue::fake([BuildVersionJob::class]);
    $this->project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($this->project);
    $this->draft = Message::factory()->for($this->project)->assistant()->create([
        'plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => "# Spec\n\n## Objetivo\nTrocas.",
    ]);
});

afterEach(fn () => File::deleteDirectory($this->path));

it('writes the draft as SPEC.md in an app spec version and marks it approved', function (): void {
    $version = app(ApproveSpecDraft::class)->handle($this->draft, $this->project->owner);

    expect($version->summary)->toBe('Spec do app')
        ->and($version->source)->toBe(VersionSource::Chat)
        ->and(app(ProjectWorkspace::class)->readFile($this->project, 'SPEC.md'))->toContain('## Objetivo')
        ->and($this->draft->refresh()->spec_state)->toBe(SpecDraftState::Approved);
    Queue::assertPushed(BuildVersionJob::class);
});

it('refuses while the agent works', function (): void {
    Message::factory()->for($this->project)->assistant()->create(['status' => MessageStatus::Running]);

    expect(fn () => app(ApproveSpecDraft::class)->handle($this->draft, $this->project->owner))->toThrow(GenerationInProgress::class);
    expect($this->draft->refresh()->spec_state)->toBe(SpecDraftState::Pending);
});

it('refuses a draft that was already decided, so a second approval builds nothing', function (): void {
    app(ApproveSpecDraft::class)->handle($this->draft, $this->project->owner);

    expect(fn () => app(ApproveSpecDraft::class)->handle($this->draft, $this->project->owner))->toThrow(SpecDraftNotPending::class);
    expect($this->project->versions()->count())->toBe(1);
});

it('refuses a discarded draft passed in from a stale page', function (): void {
    $stale = $this->draft->replicate()->setRawAttributes($this->draft->getAttributes());
    $this->draft->update(['spec_state' => SpecDraftState::Discarded]);

    expect(fn () => app(ApproveSpecDraft::class)->handle($stale, $this->project->owner))->toThrow(SpecDraftNotPending::class);
});
