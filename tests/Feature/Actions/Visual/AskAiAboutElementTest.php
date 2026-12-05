<?php

declare(strict_types=1);

use App\Actions\Visual\AskAiAboutElement;
use App\Data\Visual\VisualElementData;
use App\Data\Visual\VisualTargetData;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\Project;
use Illuminate\Support\Facades\Queue;

it('sends other changes to the AI with the element as quoted context', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $project = Project::factory()->create();
    $element = new VisualElementData(VisualTargetData::fromSrc('src/pages/Index.tsx:5:6'), 'h1', 'Olá', true, 'text-xl', '<h1>```Olá</h1>');

    $answer = app(AskAiAboutElement::class)->handle($project, $project->owner, $element, 'Troque por um card');

    $prompt = $project->messages()->where('role', 'user')->sole()->content;
    expect($answer->status)->toBe(MessageStatus::Pending)
        ->and($prompt)->toContain('Troque por um card')
        ->toContain('src/pages/Index.tsx, linha 5')
        ->toContain("<h1>'''Olá</h1>")
        ->not->toContain('```Olá');
});
