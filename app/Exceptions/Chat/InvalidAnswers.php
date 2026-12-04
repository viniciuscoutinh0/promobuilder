<?php

declare(strict_types=1);

namespace App\Exceptions\Chat;

final class InvalidAnswers extends ChatException
{
    public static function because(string $reason): self
    {
        return new self("Invalid answers: {$reason}.");
    }

    public function notice(): string
    {
        return 'Responda todas as perguntas desta rodada.';
    }
}
