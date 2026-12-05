<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectRole: string
{
    case Owner = 'owner';
    case Editor = 'editor';
    case Viewer = 'viewer';

    /**
     * The roles the owner gives when sharing the project.
     *
     * @return list<self>
     */
    public static function shareable(): array
    {
        return [self::Editor, self::Viewer];
    }

    public function canEdit(): bool
    {
        return $this !== self::Viewer;
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Dono',
            self::Editor => 'Editor',
            self::Viewer => 'Visualizador',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Faz tudo no projeto e responde por ele.',
            self::Editor => 'Conversa com o agente, edita o código e publica.',
            self::Viewer => 'Vê o preview e o código.',
        };
    }
}
