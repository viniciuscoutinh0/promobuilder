<?php

declare(strict_types=1);

namespace App\Data\Emails;

/**
 * What an app asked to send: a template, its variables and the recipients, already validated.
 */
final readonly class AppEmailRequestData
{
    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  array<string, mixed>  $vars
     * @param  list<array{filename: string, contents: string}>  $attachments  decoded files
     */
    public function __construct(
        public string $template,
        public array $to,
        public array $cc = [],
        public array $bcc = [],
        public ?string $replyTo = null,
        public array $vars = [],
        public array $attachments = [],
    ) {}

    /**
     * @return array{to: list<string>, cc: list<string>, bcc: list<string>}
     */
    public function recipients(): array
    {
        return ['to' => $this->to, 'cc' => $this->cc, 'bcc' => $this->bcc];
    }
}
