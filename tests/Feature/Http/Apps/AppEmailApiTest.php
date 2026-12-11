<?php

declare(strict_types=1);

use App\Enums\EmailSendStatus;
use App\Enums\HostKind;
use App\Jobs\SendAppEmailJob;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\Version;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function projectSendingEmails(): Project
{
    config()->set('promobuilder.invite_domains', ['promofarma.com.br']);
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->tested()->create()->id, 'extra_domains' => ['fornecedor.com']]);
    $project = Project::factory()->create(['emails_enabled_at' => now()]);
    Version::factory()->for($project)->create(['email_templates' => [
        'aviso' => ['subject' => 'Aviso', 'variables' => ['nome' => 'string'], 'html' => '<p>Oi {{nome}}</p>'],
    ]]);

    return $project;
}

it('accepts an email from the app and answers with its id', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    $project = projectSendingEmails();

    $response = asApp($project)->postJson(apiUrl($project, '/emails'), ['template' => 'aviso', 'to' => 'Ana@promofarma.com.br', 'cc' => ['joao@fornecedor.com'], 'vars' => ['nome' => 'Ana']])
        ->assertAccepted()
        ->assertJsonPath('status', 'queued');

    expect(EmailSend::query()->sole())
        ->id->toBe($response->json('id'))
        ->recipients->toBe(['to' => ['ana@promofarma.com.br'], 'cc' => ['joao@fornecedor.com'], 'bcc' => []]);
    Queue::assertPushed(SendAppEmailJob::class);
});

it('refuses recipients outside the allowed domains or too many of them', function (array $payload, string $error): void {
    Queue::fake([SendAppEmailJob::class]);
    $project = projectSendingEmails();

    asApp($project)->postJson(apiUrl($project, '/emails'), ['template' => 'aviso', 'vars' => ['nome' => 'Ana'], ...$payload])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid')
        ->assertJsonStructure(['error' => ['fields' => [$error]]]);

    Queue::assertNothingPushed();
})->with([
    'other domain' => [['to' => ['x@gmail.com']], 'to'],
    'subdomain' => [['to' => ['x@mail.promofarma.com.br']], 'to'],
    'reply to outside' => [['to' => ['a@promofarma.com.br'], 'replyTo' => 'x@gmail.com'], 'to'],
    'eleven' => [['to' => array_map(fn (int $i): string => "p{$i}@promofarma.com.br", range(1, 11))], 'to'],
    'no recipient' => [['to' => []], 'to'],
    'not an email' => [['to' => ['ana']], 'to.0'],
    'bad template name' => [['to' => ['a@promofarma.com.br'], 'template' => '../x'], 'template'],
    'wrong variables' => [['to' => ['a@promofarma.com.br'], 'vars' => ['nome' => 'Ana', 'extra' => 1]], 'vars'],
]);

it('answers with the code the SDK reads when the app cannot send', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    $project = projectSendingEmails();
    $send = fn () => asApp($project)->postJson(apiUrl($project, '/emails'), ['template' => 'aviso', 'to' => ['a@promofarma.com.br'], 'vars' => ['nome' => 'A']]);

    asApp($project)->postJson(apiUrl($project, '/emails'), ['template' => 'outro', 'to' => ['a@promofarma.com.br']])
        ->assertNotFound()->assertJsonPath('error.code', 'not_found');

    MailSettings::current()->update(['daily_limit' => 0]);
    $send()->assertTooManyRequests()->assertJsonPath('error.code', 'email_limit');

    $project->update(['emails_enabled_at' => null]);
    $send()->assertForbidden()->assertJsonPath('error.code', 'emails_disabled');
});

it('sends from the published app with the templates of the published version', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    $project = projectSendingEmails();
    $published = Version::factory()->for($project)->create(['email_templates' => [
        'publicado' => ['subject' => 'Publicado', 'variables' => [], 'html' => '<p>Oi</p>'],
    ]]);
    $project->update(['published_version_id' => $published->id]);

    test()->withCredentials()->withUnencryptedCookie('pb_app', hostSession(HostKind::App, $project))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json'])
        ->postJson("http://{$project->slug}.apps.test/_api/emails", ['template' => 'publicado', 'to' => ['a@promofarma.com.br']])
        ->assertAccepted();

    expect(EmailSend::query()->sole())->environment->value->toBe('production')->version_id->toBe($published->id);
});

it('keeps attachments on disk for the job and only their name and size in the log', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    Storage::fake('local');
    $project = projectSendingEmails();
    $pdf = "%PDF-1.4\n%%EOF";

    asApp($project)->postJson(apiUrl($project, '/emails'), [
        'template' => 'aviso', 'to' => ['a@promofarma.com.br'], 'vars' => ['nome' => 'A'],
        'attachments' => [['filename' => 'nota.pdf', 'content' => base64_encode($pdf)]],
    ])->assertAccepted();

    expect(EmailSend::query()->sole()->attachments)->toBe([['filename' => 'nota.pdf', 'size' => strlen($pdf)]])
        ->and(array_map(Storage::disk('local')->get(...), Storage::disk('local')->allFiles()))->toBe([$pdf]);
    Queue::assertPushed(SendAppEmailJob::class, fn (SendAppEmailJob $job): bool => ! str_contains(serialize($job), base64_encode($pdf)));
});

it('refuses attachments that are too many, too large or not what they say', function (array $attachments, string $message): void {
    Queue::fake([SendAppEmailJob::class]);
    Storage::fake('local');
    $project = projectSendingEmails();

    asApp($project)->postJson(apiUrl($project, '/emails'), ['template' => 'aviso', 'to' => ['a@promofarma.com.br'], 'vars' => ['nome' => 'A'], 'attachments' => $attachments])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid')
        ->assertJson(fn ($json) => $json->where('error.message', fn (string $text): bool => str_contains($text, $message))->etc());

    expect(EmailSend::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'four files' => [array_fill(0, 4, ['filename' => 'a.csv', 'content' => base64_encode('a,b')]), '3'],
    'over 5 MB' => [[['filename' => 'a.csv', 'content' => base64_encode(str_repeat('a', 5 * 1024 * 1024 + 1))]], 'up to 5 MB'],
    'program as pdf' => [[['filename' => 'nota.pdf', 'content' => base64_encode("MZ\x90\x00")]], 'is not a .pdf'],
    'not base64' => [[['filename' => 'nota.pdf', 'content' => '%%%']], 'base64'],
]);

it('tells the app where an email it sent stands, and nothing about another project\'s', function (): void {
    $project = projectSendingEmails();
    $send = EmailSend::factory()->for($project)->sent()->create();
    $other = EmailSend::factory()->create();

    asApp($project)->getJson(apiUrl($project, "/emails/{$send->id}"))
        ->assertOk()
        ->assertJson(['id' => $send->id, 'status' => 'sent', 'sentAt' => $send->sent_at->toIso8601String()]);

    asApp($project)->getJson(apiUrl($project, "/emails/{$other->id}"))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
});

it('shows an email being handed to the provider as still queued', function (): void {
    $project = projectSendingEmails();
    $send = EmailSend::factory()->for($project)->create(['status' => EmailSendStatus::Sending]);

    asApp($project)->getJson(apiUrl($project, "/emails/{$send->id}"))->assertOk()->assertJsonPath('status', 'queued');
});
