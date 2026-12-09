<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Nakanos\EnsureNakanos;
use App\Data\Chat\ChatRequestData;
use App\Enums\MessageKind;
use App\Enums\ProjectKind;
use App\Exceptions\Chat\ChatException;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Services\Workspace\ProjectSpec;

/**
 * Ends the interview and builds the app from SPEC.md (ADR 0006): the pending draft, if any, is
 * approved first. With open questions left, the agent assumes the recommended options.
 */
final readonly class BuildFromSpec
{
    public const string REQUEST = 'Construa o app seguindo o SPEC.md.';

    public const string DECK_REQUEST = 'Monte a apresentação seguindo o roteiro do SPEC.md.';

    private const string SKIPPING_REQUEST = 'Pule as perguntas restantes. Para o que ainda não foi decidido, assuma as opções recomendadas e registre-as em '
        .'"'.ProjectSpec::ASSUMED_DECISIONS.'" no SPEC.md. Depois ';

    public function __construct(
        private EnsureNakanos $ensureNakanos,
        private ApproveSpecDraft $approveSpecDraft,
        private SendMessage $sendMessage,
    ) {}

    /**
     * @param  Message|null  $draft  The pending spec draft to approve before building.
     * @return Message The pending answer.
     *
     * @throws ChatException
     */
    public function handle(Project $project, User $user, ?Message $draft, bool $skippingQuestions = false): Message
    {
        // Checked before the approval: a person without nakanos must not leave an approved spec nobody builds.
        $this->ensureNakanos->handle($user);

        if ($draft !== null) {
            $this->approveSpecDraft->handle($draft, $user);
        }

        return $this->sendMessage->handle($project, $user, ChatRequestData::followUp(
            ($skippingQuestions ? self::SKIPPING_REQUEST.$this->lowerFirst($this->request($project)) : $this->request($project)),
            MessageKind::BuildSpec,
        ));
    }

    private function request(Project $project): string
    {
        return $project->kind === ProjectKind::Deck ? self::DECK_REQUEST : self::REQUEST;
    }

    private function lowerFirst(string $text): string
    {
        return mb_strtolower(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
}
