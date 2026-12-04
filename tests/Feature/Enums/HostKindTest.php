<?php

declare(strict_types=1);

use App\Enums\HostKind;
use App\Models\Project;

it('builds a browser-style origin without default ports', function (string $appUrl, string $origin): void {
    config()->set('app.url', $appUrl);
    config()->set('promobuilder.preview_domain', 'preview.example.com');
    $project = new Project(['public_id' => 'abc']);

    expect(HostKind::Preview->origin($project))->toBe($origin);
})->with([
    ['https://builder.example.com:443', 'https://abc.preview.example.com'],
    ['http://builder.example.com:80', 'http://abc.preview.example.com'],
    ['http://builder.example.com:8080', 'http://abc.preview.example.com:8080'],
]);

it('addresses the preview by public id and the published app by slug', function (): void {
    $project = Project::factory()->create(['slug' => 'painel']);

    expect(HostKind::Preview->entryUrl($project, 'c0de'))->toBe("http://{$project->public_id}.preview.test/__pb/auth?code=c0de")
        ->and(HostKind::App->entryUrl($project, 'c0de'))->toBe('http://painel.'.config('promobuilder.apps_domain').'/__pb/auth?code=c0de')
        ->and(HostKind::Preview->findProject($project->public_id)?->id)->toBe($project->id)
        ->and(HostKind::App->findProject('painel')?->id)->toBe($project->id)
        ->and(HostKind::App->findProject($project->public_id))->toBeNull();
});
