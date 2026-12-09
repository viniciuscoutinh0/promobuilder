<?php

declare(strict_types=1);

namespace App\Actions\Visual;

use App\Actions\Chat\SendMessage;
use App\Ai\Prompts\QuotedBlock;
use App\Data\Chat\ChatRequestData;
use App\Data\Visual\VisualElementData;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;

/**
 * A change to a picked element that is not plain text or classes: sent to the AI as a chat prompt,
 * with the element's location and source as context.
 */
final readonly class AskAiAboutElement
{
    public function __construct(private SendMessage $sendMessage) {}

    public function handle(Project $project, User $user, VisualElementData $element, string $instruction): Message
    {
        $target = $element->target;

        $prompt = $target->isDeckField()
            ? QuotedBlock::fence(
                "{$instruction}\n\nTexto selecionado no preview: o campo {$target->field} do deck em {$target->path}.",
                "o slide atual em {$target->path}",
                $element->snippet,
                'ts',
            )
            : QuotedBlock::fence(
                "{$instruction}\n\nElemento selecionado no preview: <{$element->tag}> em {$target->path}, linha {$target->line}.",
                'o código atual do elemento',
                $element->snippet,
                'tsx',
            );

        return $this->sendMessage->handle($project, $user, ChatRequestData::typed($prompt));
    }
}
