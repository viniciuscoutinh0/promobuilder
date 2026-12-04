<?php

declare(strict_types=1);

namespace App\Enums;

enum BuildStatus: string
{
    case Pending = 'pending';
    case Building = 'building';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando build',
            self::Building => 'Em build',
            self::Succeeded => 'Pronto',
            self::Failed => 'Falhou',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Building => 'zinc',
            self::Succeeded => 'green',
            self::Failed => 'red',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed], true);
    }

    /**
     * The values of a build not finished yet: waiting or running.
     *
     * @return list<string>
     */
    public static function unfinishedValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => ! $status->isFinal()),
        ));
    }
}
