<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Enums\MessageKind;
use App\Enums\SkillSource;

/**
 * A request to the agent, as SendMessage stores it.
 */
final readonly class ChatRequestData
{
    /**
     * @param  list<int>  $skills  Catalog skills for SkillSource::Tagged or Carried; ignored otherwise.
     * @param  list<int>  $attachments  Ids of the project files attached to the request.
     * @param  array<string, AnswerData>|null  $answers  By question id, for MessageKind::Answers.
     */
    public function __construct(
        public string $content,
        public MessageKind $kind = MessageKind::Prompt,
        public SkillSource $skillSource = SkillSource::Tagged,
        public array $skills = [],
        public array $attachments = [],
        public bool $planMode = false,
        public ?array $answers = null,
        public ?int $autofixAttempt = null,
    ) {}

    /**
     * A request the person typed, with the skills they tagged on it.
     *
     * @param  list<int>  $attachments
     * @param  list<int>  $skills
     */
    public static function typed(string $content, bool $planMode = false, array $attachments = [], array $skills = []): self
    {
        return new self($content, planMode: $planMode, attachments: $attachments, skills: $skills);
    }

    /**
     * A request the platform sends on top of the last typed one.
     */
    public static function followUp(string $content, MessageKind $kind, bool $planMode = false): self
    {
        return new self($content, $kind, SkillSource::InheritLatest, planMode: $planMode);
    }
}
