<?php

declare(strict_types=1);

namespace App\Data\HouseData;

use App\Enums\GrantableKind;
use App\Enums\GrantStatus;
use App\Models\Dataset;
use App\Models\NamedQuery;

/** One source on the project's "Dados da empresa", with what the owner can do with it. */
final readonly class DataSourceOptionData
{
    public function __construct(
        public GrantableKind $kind,
        public Dataset|NamedQuery $source,
        /** The owner's request, for a restricted source not yet usable. */
        public ?GrantStatus $status = null,
        /** A free source this project added, which the owner can take out. */
        public bool $removable = false,
    ) {}

    public function key(): string
    {
        return $this->kind->value.'-'.$this->source->id;
    }
}
