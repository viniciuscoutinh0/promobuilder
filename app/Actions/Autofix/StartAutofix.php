<?php

declare(strict_types=1);

namespace App\Actions\Autofix;

use App\Actions\Chat\SendMessage;
use App\Ai\Prompts\QuotedBlock;
use App\Data\Chat\ChatRequestData;
use App\Enums\BuildStatus;
use App\Enums\MessageKind;
use App\Enums\SkillSource;
use App\Exceptions\Chat\ChatException;
use App\Models\Message;
use App\Models\User;
use App\Models\Version;
use App\Queries\Chat\PreviousRequestQuery;
use Illuminate\Support\Str;

/**
 * Asks the agent to repair a failed build. Automatic runs stop after MAX_ATTEMPTS; a person
 * asking for a fix starts a new series.
 */
final readonly class StartAutofix
{
    public const int MAX_ATTEMPTS = 2;

    private const int LOG_CHARS = 4000;

    public function __construct(
        private SendMessage $sendMessage,
        private PreviousRequestQuery $previousRequest,
    ) {}

    /**
     * The automatic run after a build failed, billed to whoever produced the broken version and
     * only while they may still edit the project.
     *
     * @return Message|null The pending answer, or null when no fix was started.
     */
    public function handle(Version $version): ?Message
    {
        // Only failures a code change can repair, and only so many in a row.
        if ($version->build_failure?->agentCanFix() !== true || $version->autofix_attempt >= self::MAX_ATTEMPTS) {
            return null;
        }

        $author = $version->creator;

        return $author === null ? null : $this->start($version, $author, $version->autofix_attempt + 1);
    }

    /**
     * "Corrigir" on a failed build: a new series of attempts, billed to whoever asked.
     *
     * @return Message|null The pending answer, or null when no fix was started.
     */
    public function requested(Version $version, User $user): ?Message
    {
        return $this->start($version, $user, 1);
    }

    private function start(Version $version, User $user, int $attempt): ?Message
    {
        $project = $version->project()->firstOrFail();

        if ($version->build_status !== BuildStatus::Failed || ! $user->can('update', $project)) {
            return null;
        }

        $request = new ChatRequestData(
            QuotedBlock::fence(
                "O build da versão {$version->number} falhou. Corrija a causa para o build voltar a passar, sem mudar o comportamento que foi pedido.",
                'a saída do build',
                Str::of((string) $version->build_log)->trim()->substr(-self::LOG_CHARS)->toString(),
            ),
            MessageKind::Autofix,
            SkillSource::Carried,
            skills: $this->requestSkills($version),
            autofixAttempt: $attempt,
        );

        try {
            return $this->sendMessage->handle($project, $user, $request);
        } catch (ChatException) {
            // Busy project or spent quota: the failed build stays visible with its "Corrigir" button.
            return null;
        }
    }

    /**
     * The skills tagged on the request the broken version answered: the fix follows them too (ADR 0008).
     *
     * @return list<int>
     */
    private function requestSkills(Version $version): array
    {
        $answer = $version->message_id === null ? null : Message::query()->find($version->message_id, ['id', 'project_id']);

        return $answer === null ? [] : ($this->previousRequest->handle($answer)?->skills ?? []);
    }
}
