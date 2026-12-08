<?php

declare(strict_types=1);

namespace App\Data\Emails;

final readonly class RenderedEmailData
{
    public function __construct(
        public string $subject,
        public string $html,
        public string $text,
    ) {}
}
