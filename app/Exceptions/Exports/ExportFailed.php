<?php

declare(strict_types=1);

namespace App\Exceptions\Exports;

use RuntimeException;
use Throwable;

/**
 * The exporter could not make the file. The message is for the person who asked.
 */
final class ExportFailed extends RuntimeException
{
    public static function tookTooLong(): self
    {
        return new self('A exportação passou de 120 segundos. Tente de novo; se continuar, reduza os dados dos slides.');
    }

    public static function unavailable(?Throwable $previous = null): self
    {
        return new self('O serviço de exportação não respondeu. Tente de novo em alguns minutos.', 0, $previous);
    }

    public static function unexpected(): self
    {
        return new self('A exportação falhou. Tente de novo em alguns minutos.');
    }

    public static function lost(): self
    {
        return new self('A exportação não terminou. Tente de novo.');
    }

    public static function refused(string $reason): self
    {
        return new self("Não foi possível exportar a apresentação: {$reason}");
    }
}
