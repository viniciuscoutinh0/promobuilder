<?php

declare(strict_types=1);

use App\Actions\Auth\IssueHostCode;
use App\Enums\HostKind;
use App\Models\Project;
use App\Models\Version;

// Routes bind the preview domain at boot: phpunit.xml sets PROMOBUILDER_PREVIEW_DOMAIN=preview.test.
function previewUrl(Project $project, string $path): string
{
    return "http://{$project->public_id}.preview.test{$path}";
}

it('exchanges the code for a preview cookie and opens the app', function (): void {
    $project = Project::factory()->create();
    $code = app(IssueHostCode::class)->handle(HostKind::Preview, $project, $project->owner);

    $this->get(previewUrl($project, '/__pb/auth?code='.$code))
        ->assertRedirect('/')
        ->assertCookie('pb_preview', encrypted: false);
});

it('answers the nginx check with the version to serve', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 4]);
    $code = app(IssueHostCode::class)->handle(HostKind::Preview, $project, $project->owner);
    $token = $this->get(previewUrl($project, '/__pb/auth?code='.$code))->getCookie('pb_preview', decrypt: false)->getValue();

    $this->withUnencryptedCookie('pb_preview', $token)
        ->get(previewUrl($project, '/__pb/check'))
        ->assertNoContent()
        ->assertHeader('X-Preview-Version', '4');
});

it('rejects the nginx check without a valid cookie', function (): void {
    $project = Project::factory()->create();

    $this->get(previewUrl($project, '/__pb/check'))->assertUnauthorized();
    $this->withUnencryptedCookie('pb_preview', 'forged')->get(previewUrl($project, '/__pb/check'))->assertUnauthorized();
});

it('rejects a bad code', function (): void {
    $project = Project::factory()->create();

    $this->get(previewUrl($project, '/__pb/auth?code=nope'))->assertForbidden();
});

it('returns not found for unknown projects', function (): void {
    $this->get('http://'.str_repeat('a', 26).'.preview.test/__pb/check')->assertNotFound();
});

it('does not start a platform session on the preview host', function (): void {
    $project = Project::factory()->create();

    $response = $this->get(previewUrl($project, '/__pb/check'));

    $names = array_map(fn ($cookie): string => $cookie->getName(), $response->headers->getCookies());

    expect($names)->not->toContain(config('session.cookie'))->not->toContain('XSRF-TOKEN');
});

it('marks the preview cookie secure when the platform runs on https', function (): void {
    config()->set('app.url', 'https://builder.example.com');
    $project = Project::factory()->create();
    $code = app(IssueHostCode::class)->handle(HostKind::Preview, $project, $project->owner);

    $cookie = $this->get(previewUrl($project, '/__pb/auth?code='.$code))->getCookie('__Host-pb_preview', decrypt: false);

    expect($cookie->isSecure())->toBeTrue();
});
