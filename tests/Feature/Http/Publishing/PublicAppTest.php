<?php

declare(strict_types=1);

use App\Actions\Publishing\PublishVersion;
use App\Enums\AppAccess;
use App\Models\Project;
use App\Models\Version;

// ADR 0024: a published app open to anyone on the network, anonymous until the visitor signs in.
usesTemporaryAppDatabases();

function publicApp(): Project
{
    $project = Project::factory()->create(['slug' => 'pesquisa', 'app_access' => AppAccess::Public]);
    $published = Version::factory()->for($project)->create(['number' => 1, 'app_config' => ['tables' => [], 'queries' => []]]);
    app(PublishVersion::class)->handle($published, $project->owner);

    return $project->refresh();
}

it('lets nginx serve a public app to visitors without a session', function (): void {
    $project = publicApp();

    $this->get('http://pesquisa.apps.test/__pb/check')
        ->assertNoContent()
        ->assertHeader('X-App-Version', '1');
    $this->withUnencryptedCookie('pb_app', 'forged')->get('http://pesquisa.apps.test/__pb/check')->assertNoContent();
});

it('keeps the preview of a public app behind the members login', function (): void {
    $project = publicApp();

    $this->get("http://{$project->public_id}.preview.test/__pb/check")->assertUnauthorized();
});
