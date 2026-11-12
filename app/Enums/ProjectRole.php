<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectRole: string
{
    case Owner = 'owner';
    case Editor = 'editor';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Dono',
            self::Editor => 'Editor',
            self::Viewer => 'Leitor',
        };
    }

    public function canEdit(): bool
    {
        return $this !== self::Viewer;
    }
}
