<?php

declare(strict_types=1);

use App\Actions\Preview\ExchangePreviewCode;
use App\Actions\Preview\IssuePreviewCode;
use App\Actions\Preview\ResolvePreviewVersion;
use App\Exceptions\Preview\PreviewAccessDenied;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Auth\HostSessionStore;
use Illuminate\Support\Facades\Cache;

it('issues a single-use code that becomes a session token for the same project', function (): void {
    $project = Project::factory()->create();
    $code = app(IssuePreviewCode::class)->handle($project, $project->owner);

    $token = app(ExchangePreviewCode::class)->handle($project, $code);

    expect($token)->toHaveLength(64)
        ->and(fn () => app(ExchangePreviewCode::class)->handle($project, $code))->toThrow(PreviewAccessDenied::class);
});

it('rejects a code issued for another project', function (): void {
    $project = Project::factory()->create();
    $code = app(IssuePreviewCode::class)->handle($project, $project->owner);

    expect(fn () => app(ExchangePreviewCode::class)->handle(Project::factory()->create(), $code))
        ->toThrow(PreviewAccessDenied::class);
});

it('rejects an expired code', function (): void {
    $project = Project::factory()->create();
    $code = app(IssuePreviewCode::class)->handle($project, $project->owner);

    $this->travel(2)->minutes();

    expect(fn () => app(ExchangePreviewCode::class)->handle($project, $code))->toThrow(PreviewAccessDenied::class);
});

it('refuses to issue a code to someone who cannot view the project', function (): void {
    expect(fn () => app(IssuePreviewCode::class)->handle(Project::factory()->create(), User::factory()->create()))
        ->toThrow(PreviewAccessDenied::class);
});

it('resolves the newest successfully built version for a valid token', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 1]);
    Version::factory()->for($project)->create(['number' => 2]);
    Version::factory()->for($project)->failedBuild()->create(['number' => 3]);
    $token = app(ExchangePreviewCode::class)->handle($project, app(IssuePreviewCode::class)->handle($project, $project->owner));

    expect(app(ResolvePreviewVersion::class)->handle($project, $token))->toBe(2);
});

it('denies the token once the user loses access to the project', function (): void {
    $project = Project::factory()->create();
    $member = User::factory()->create();
    $membership = $project->members()->create(['user_id' => $member->id, 'role' => 'viewer']);
    $token = app(ExchangePreviewCode::class)->handle($project, app(IssuePreviewCode::class)->handle($project, $member));

    $membership->delete();

    expect(fn () => app(ResolvePreviewVersion::class)->handle($project, $token))->toThrow(PreviewAccessDenied::class);
});

it('denies a token from another project', function (): void {
    $project = Project::factory()->create();
    $token = app(ExchangePreviewCode::class)->handle($project, app(IssuePreviewCode::class)->handle($project, $project->owner));

    expect(fn () => app(ResolvePreviewVersion::class)->handle(Project::factory()->create(), $token))
        ->toThrow(PreviewAccessDenied::class);
});

it('refuses a code while another request is consuming it', function (): void {
    $project = Project::factory()->create();
    $code = app(IssuePreviewCode::class)->handle($project, $project->owner);
    $lock = Cache::lock(app(HostSessionStore::class)->codeKey(IssuePreviewCode::SCOPE, $code).':lock', 10);
    $lock->get();

    expect(fn () => app(ExchangePreviewCode::class)->handle($project, $code))->toThrow(PreviewAccessDenied::class);

    $lock->release();
});
