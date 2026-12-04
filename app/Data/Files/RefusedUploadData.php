<?php

declare(strict_types=1);

namespace App\Data\Files;

use App\Enums\UploadRefusal;

/**
 * An upload that was not kept, and why.
 */
final readonly class RefusedUploadData
{
    public function __construct(
        public string $name,
        public UploadRefusal $reason,
    ) {}

    public function message(): string
    {
        return $this->reason->label($this->name);
    }
}
