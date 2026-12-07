<?php

declare(strict_types=1);

namespace App\Enums;

enum NakanoTransactionKind: string
{
    case Initial = 'initial';
    case TopUp = 'top_up';
    case Answer = 'answer';
    case Evals = 'evals';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Saldo inicial',
            self::TopUp => 'Ajuste do admin',
            self::Answer => 'Resposta do agente',
            self::Evals => 'Recarga das evals',
        };
    }
}
