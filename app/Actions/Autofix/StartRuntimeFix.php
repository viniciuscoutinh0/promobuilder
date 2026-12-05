<?php

declare(strict_types=1);

namespace App\Actions\Autofix;

use App\Actions\Chat\SendMessage;
use App\Ai\Prompts\QuotedBlock;
use App\Data\Chat\ChatRequestData;
use App\Enums\MessageKind;
use App\Exceptions\Chat\ChatException;
use App\Exceptions\Chat\RuntimeFixLimitReached;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Queries\Chat\RuntimeFixesInARowQuery;
use Illuminate\Support\Str;

/**
 * "Corrigir" on an error the preview reported (docs/design.md, 8f). Like the build auto-fix, at
 * most StartAutofix::MAX_ATTEMPTS in a row: then the person describes the problem in the chat.
 */
final readonly class StartRuntimeFix
{
    private const int ERROR_CHARS = 3000;

    public function __construct(
        private SendMessage $sendMessage,
        private RuntimeFixesInARowQuery $fixesInARow,
    ) {}

    /**
     * @return Message The pending answer.
     *
     * @throws RuntimeFixLimitReached
     * @throws ChatException
     */
    public function handle(Project $project, User $user, string $message, string $stack = ''): Message
    {
        if ($this->fixesInARow->handle($project) >= StartAutofix::MAX_ATTEMPTS) {
            throw RuntimeFixLimitReached::after($project, StartAutofix::MAX_ATTEMPTS);
        }

        return $this->sendMessage->handle($project, $user, ChatRequestData::followUp(
            QuotedBlock::fence(
                'O preview mostrou um erro em tempo de execução. Encontre e corrija a causa.',
                'o erro capturado',
                Str::limit(trim($message."\n".$stack), self::ERROR_CHARS),
            ),
            MessageKind::RuntimeFix,
        ));
    }
}
