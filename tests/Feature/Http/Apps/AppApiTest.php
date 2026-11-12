<?php

declare(strict_types=1);

use App\Actions\Preview\ExchangePreviewCode;
use App\Actions\Preview\IssuePreviewCode;
use App\Enums\AppEnvironment;
use App\Enums\ProjectRole;
use App\Models\AppRecord;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;

/**
 * Preview session for $user on $project, as the browser would hold it after /__pb/auth.
 */
function previewToken(Project $project, ?User $user = null): string
{
    $code = app(IssuePreviewCode::class)->handle($project, $user ?? $project->owner);

    return app(ExchangePreviewCode::class)->handle($project, $code);
}

function apiUrl(Project $project, string $path): string
{
    return "http://{$project->public_id}.preview.test/_api{$path}";
}

function projectWithCollections(array $collections = ['tasks' => 'per-user', 'products' => 'shared']): Project
{
    $project = Project::factory()->create();
    Version::factory()->for($project)->create([
        'number' => 1,
        'app_config' => ['collections' => collect($collections)->map(fn (string $access): array => ['access' => $access])->all()],
    ]);

    return $project;
}

function asApp(Project $project, ?User $user = null)
{
    return test()->withCredentials()->withUnencryptedCookie('pb_preview', previewToken($project, $user))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json']);
}

it('returns the signed in user', function (): void {
    $project = projectWithCollections();

    asApp($project)->getJson(apiUrl($project, '/me'))
        ->assertOk()
        ->assertExactJson(['id' => $project->owner->id, 'name' => $project->owner->name, 'email' => $project->owner->email]);
});

it('rejects requests without a valid preview session', function (): void {
    $project = projectWithCollections();

    $this->withHeaders(['X-PromoBuilder' => '1'])->getJson(apiUrl($project, '/me'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated');

    $this->withCredentials()->withUnencryptedCookie('pb_preview', previewToken(projectWithCollections()))
        ->withHeaders(['X-PromoBuilder' => '1'])
        ->getJson(apiUrl($project, '/me'))
        ->assertUnauthorized();
});

it('rejects requests that did not come from the app itself', function (array $headers): void {
    $project = projectWithCollections();

    $this->withCredentials()->withUnencryptedCookie('pb_preview', previewToken($project))
        ->withHeaders($headers + ['Accept' => 'application/json'])
        ->postJson(apiUrl($project, '/db/products'), ['data' => ['name' => 'x']])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'forbidden');

    expect(AppRecord::query()->count())->toBe(0);
})->with([
    'no client header' => [[]],
    'another site' => [['X-PromoBuilder' => '1', 'Sec-Fetch-Site' => 'same-site']],
]);

it('rejects users who lost access to the project', function (): void {
    $project = projectWithCollections();
    $member = User::factory()->create();
    $project->members()->create(['user_id' => $member->id, 'role' => ProjectRole::Viewer]);
    $request = asApp($project, $member);
    $project->members()->where('user_id', $member->id)->delete();

    $request->getJson(apiUrl($project, '/me'))->assertForbidden();
});

it('creates, reads, updates and deletes records', function (): void {
    $project = projectWithCollections();

    $created = asApp($project)->postJson(apiUrl($project, '/db/tasks'), ['data' => ['title' => 'Comprar', 'done' => false]])
        ->assertCreated()
        ->assertJsonPath('title', 'Comprar')
        ->assertJsonPath('ownerId', $project->owner_id)
        ->json();

    expect($created)->toHaveKeys(['id', 'createdAt', 'updatedAt']);
    $url = apiUrl($project, '/db/tasks/'.$created['id']);

    asApp($project)->getJson($url)->assertOk()->assertJsonPath('done', false);
    asApp($project)->patchJson($url, ['data' => ['done' => true]])->assertOk()->assertJsonPath('done', true)->assertJsonPath('title', 'Comprar');
    asApp($project)->deleteJson($url)->assertNoContent();
    asApp($project)->getJson($url)->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('lists records with filters and pagination', function (): void {
    $project = projectWithCollections();
    AppRecord::factory()->for($project)->create(['collection' => 'products', 'data' => ['name' => 'A', 'active' => true]]);
    AppRecord::factory()->for($project)->create(['collection' => 'products', 'data' => ['name' => 'B', 'active' => false]]);

    asApp($project)->getJson(apiUrl($project, '/db/products?'.http_build_query(['where' => json_encode(['active' => true]), 'perPage' => 10])))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'A')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('page', 1)
        ->assertJsonPath('perPage', 10)
        ->assertJsonPath('hasMore', false);
});

it('keeps per-user records private to their owner', function (): void {
    $project = projectWithCollections();
    $editor = User::factory()->create();
    $project->members()->create(['user_id' => $editor->id, 'role' => ProjectRole::Editor]);
    $record = AppRecord::factory()->for($project)->create(['collection' => 'tasks', 'owner_id' => $project->owner_id]);

    asApp($project, $editor)->getJson(apiUrl($project, '/db/tasks'))->assertOk()->assertJsonCount(0, 'data');
    asApp($project, $editor)->getJson(apiUrl($project, '/db/tasks/'.$record->id))->assertNotFound();
    asApp($project, $editor)->deleteJson(apiUrl($project, '/db/tasks/'.$record->id))->assertNotFound();
});

it('serves only collections declared in app.config.json', function (): void {
    $project = projectWithCollections(['tasks' => 'per-user']);

    asApp($project)->getJson(apiUrl($project, '/db/secrets'))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'collection_not_declared');
});

it('uses the manifest of the newest successful build', function (): void {
    $project = projectWithCollections(['tasks' => 'per-user']);
    Version::factory()->for($project)->failedBuild()->create(['number' => 2, 'app_config' => null]);
    Version::factory()->for($project)->create(['number' => 3, 'app_config' => ['collections' => ['notes' => ['access' => 'shared']]]]);

    asApp($project)->getJson(apiUrl($project, '/db/notes'))->assertOk();
    asApp($project)->getJson(apiUrl($project, '/db/tasks'))->assertNotFound();
});

it('writes preview data only to the preview environment', function (): void {
    $project = projectWithCollections();

    asApp($project)->postJson(apiUrl($project, '/db/products'), ['data' => ['name' => 'x']])->assertCreated();

    expect(AppRecord::query()->sole()->environment)->toBe(AppEnvironment::Preview);
});

it('validates the record payload', function (array $body): void {
    $project = projectWithCollections();

    asApp($project)->postJson(apiUrl($project, '/db/products'), $body)->assertUnprocessable();
})->with([
    'missing data' => [[]],
    'list instead of object' => [['data' => [1, 2]]],
    'too large' => [['data' => ['blob' => str_repeat('a', 70_000)]]],
]);

it('validates the list parameters', function (array $query): void {
    $project = projectWithCollections();

    asApp($project)->getJson(apiUrl($project, '/db/products?'.http_build_query($query)))->assertUnprocessable();
})->with([
    'where not json' => [['where' => '{bad']],
    'nested where value' => [['where' => json_encode(['a' => ['b' => 1]])]],
    'page size too big' => [['perPage' => 500]],
    'unknown order' => [['orderBy' => 'name']],
]);

it('refuses new records when the collection is full', function (): void {
    config()->set('promobuilder.apps.max_records_per_collection', 1);
    $project = projectWithCollections();
    AppRecord::factory()->for($project)->create(['collection' => 'products']);

    asApp($project)->postJson(apiUrl($project, '/db/products'), ['data' => ['name' => 'x']])
        ->assertConflict()
        ->assertJsonPath('error.code', 'collection_full');
});

it('grants no cross-origin access to the gateway', function (): void {
    $project = projectWithCollections();

    $response = $this->call('OPTIONS', apiUrl($project, '/db/products'), server: [
        'HTTP_ORIGIN' => 'http://'.str_repeat('b', 26).'.preview.test',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-promobuilder,content-type',
    ]);

    expect($response->headers->has('Access-Control-Allow-Origin'))->toBeFalse();
});

it('explains validation errors in the gateway error shape', function (): void {
    $project = projectWithCollections();

    asApp($project)->getJson(apiUrl($project, '/db/products?where='.urlencode('{"ownerId": 1}')))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid')
        ->assertJsonPath('error.message', 'where cannot filter by "ownerId": use get(id) or the per-user access rule.');
});

it('throttles before checking the session', function (): void {
    config()->set('promobuilder.apps.requests_per_minute', 2);
    $project = projectWithCollections();

    foreach (range(1, 2) as $attempt) {
        $this->withHeaders(['X-PromoBuilder' => '1'])->getJson(apiUrl($project, '/me'))->assertUnauthorized();
    }

    $this->withHeaders(['X-PromoBuilder' => '1'])->getJson(apiUrl($project, '/me'))->assertTooManyRequests();
});
