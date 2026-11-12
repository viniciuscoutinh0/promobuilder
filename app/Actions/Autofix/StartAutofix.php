<?php

declare(strict_types=1);

namespace App\Actions\Autofix;

use App\Actions\Chat\SendMessage;
use App\Enums\BuildStatus;
use App\Enums\MessageKind;
use App\Exceptions\Chat\ChatException;
use App\Models\Message;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Str;

/**
 * Asks the agent to repair a failed build. Automatic runs stop after MAX_ATTEMPTS; a person
 * asking for a fix starts a new series.
 */
final readonly class StartAutofix
{
    public const int MAX_ATTEMPTS = 2;

    private const int LOG_CHARS = 4000;

    public function __construct(private SendMessage $sendMessage) {}

    /**
     * @return Message|null The pending answer, or null when no fix was started.
     */
    public function handle(Version $version, ?User $requestedBy = null): ?Message
    {
        if ($version->build_status !== BuildStatus::Failed) {
            return null;
        }

        $attempt = $requestedBy === null ? $version->autofix_attempt + 1 : 1;

        if ($attempt > self::MAX_ATTEMPTS) {
            return null;
        }

        $project = $version->project()->firstOrFail();
        $user = $requestedBy ?? $version->creator ?? $project->owner;
        $log = Str::of((string) $version->build_log)->trim()->substr(-self::LOG_CHARS)->toString();

        $content = "O build da versão {$version->number} falhou com o erro abaixo. Corrija a causa para o build "
            ."voltar a passar, sem mudar o comportamento que foi pedido.\n\n```\n{$log}\n```";

        try {
            return $this->sendMessage->handle($project, $user, $content, MessageKind::Autofix, $attempt);
        } catch (ChatException) {
            // Busy project or spent quota: the failed build stays visible with its "Corrigir" button.
            return null;
        }
    }
}
