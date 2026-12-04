<?php

declare(strict_types=1);

namespace App\Data\Files;

use App\Enums\UploadRefusal;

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
