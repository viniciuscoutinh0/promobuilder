<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a configured model is used for (ADR 0009).
 */
enum AgentModelRole: string
{
    case Code = 'code';
    case Autofix = 'autofix';

    public function label(): string
    {
        return match ($this) {
            self::Code => 'Agente de código',
            self::Autofix => 'Autofix (última tentativa)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Code => 'Responde a todos os pedidos do chat.',
            self::Autofix => 'Entra só na última tentativa de corrigir um build que falhou.',
        };
    }

    /**
     * The role whose model this one uses when it has none of its own; null when it needs its own.
     */
    public function fallback(): ?self
    {
        return match ($this) {
            self::Code => null,
            self::Autofix => self::Code,
        };
    }

    public function column(): string
    {
        return "{$this->value}_model_id";
    }
}
