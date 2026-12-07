<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a configured model is used for (ADR 0009). The value names its column in ai_settings.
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

    public function column(): string
    {
        return "{$this->value}_model_id";
    }
}
