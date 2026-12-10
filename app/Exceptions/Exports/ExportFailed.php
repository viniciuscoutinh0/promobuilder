<?php

declare(strict_types=1);

namespace App\Exceptions\Exports;

use App\Services\Exports\ExporterClient;
use RuntimeException;
use Throwable;

/**
 * The exporter could not make the file. The message is for the person who asked. A failure that is
 * not retryable comes back the same until someone changes the deck.
 */
final class ExportFailed extends RuntimeException
{
    private function __construct(string $message, public readonly bool $retryable = true, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function tookTooLong(): self
    {
        return new self('A exportação passou de '.ExporterClient::TIMEOUT_SECONDS.' segundos. Tente de novo; se continuar, reduza os dados dos slides.');
    }

    public static function deckDidNotOpen(): self
    {
        return new self('O deck publicado não abriu para a exportação. Recarregue a apresentação e tente de novo.');
    }

    public static function unsupportedDeck(): self
    {
        return new self('A apresentação usa algo que a exportação não suporta. Peça no chat para ajustar o deck e tente de novo.', retryable: false);
    }

    public static function unavailable(?Throwable $previous = null): self
    {
        return new self('O serviço de exportação não respondeu. Tente de novo em alguns minutos.', previous: $previous);
    }

    public static function unexpected(): self
    {
        return new self('A exportação falhou. Tente de novo em alguns minutos.');
    }

    public static function lost(): self
    {
        return new self('A exportação não terminou. Tente de novo.');
    }

    public static function userGone(): self
    {
        return new self('Quem pediu a exportação não está mais na plataforma.');
    }

    public static function versionGone(): self
    {
        return new self('A versão publicada mudou. Recarregue a apresentação e tente de novo.');
    }
}
