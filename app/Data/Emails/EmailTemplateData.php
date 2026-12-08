<?php

declare(strict_types=1);

namespace App\Data\Emails;

use App\Enums\EmailVariableType;

/**
 * An email template frozen in a version: subject, declared variables and sanitized HTML (ADR 0012).
 */
final readonly class EmailTemplateData
{
    /**
     * @param  array<string, EmailVariableType>  $variables
     */
    public function __construct(
        public string $name,
        public string $subject,
        public array $variables,
        public string $html,
    ) {}

    /**
     * @param  array{subject: string, variables: array<string, string>, html: string}  $stored
     */
    public static function fromStored(string $name, array $stored): self
    {
        return new self(
            name: $name,
            subject: $stored['subject'],
            variables: array_map(EmailVariableType::from(...), $stored['variables']),
            html: $stored['html'],
        );
    }

    /**
     * @return array{subject: string, variables: array<string, string>, html: string}
     */
    public function toStored(): array
    {
        return [
            'subject' => $this->subject,
            'variables' => array_map(fn (EmailVariableType $type): string => $type->value, $this->variables),
            'html' => $this->html,
        ];
    }
}
