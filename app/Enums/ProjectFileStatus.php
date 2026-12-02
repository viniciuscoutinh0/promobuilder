<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a project file stands: its text is extracted in the background before the agent uses it.
 */
enum ProjectFileStatus: string
{
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function isReady(): bool
    {
        return $this === self::Ready;
    }

    public function isProcessing(): bool
    {
        return $this === self::Processing;
    }

    public function isFailed(): bool
    {
        return $this === self::Failed;
    }

    public function label(): string
    {
        return match ($this) {
            self::Processing => 'Processando',
            self::Ready => 'Pronto',
            self::Failed => 'Falhou',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Processing => 'amber',
            self::Ready => 'green',
            self::Failed => 'red',
        };
    }
}
