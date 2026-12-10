<?php

declare(strict_types=1);

namespace App\Exceptions\Decks;

use App\Exceptions\Exports\ExportFailed;
use RuntimeException;
use Throwable;

/**
 * A delivery could not go out. The message is for the schedule's owner and the history. Only a
 * retryable failure gets the second try: the others would fail the same way ten minutes later.
 */
final class DeliveryFailed extends RuntimeException
{
    private function __construct(string $message, public readonly bool $retryable, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function notPublished(): self
    {
        return new self('A apresentação não tem versão publicada. Publique o deck para as entregas voltarem a sair.', retryable: false);
    }

    public static function ownerLostAccess(?string $owner): self
    {
        $who = $owner ?? 'Quem salvou o agendamento';

        return new self("{$who} não pode mais cuidar deste deck. Um dono ou editor precisa salvar o agendamento para assumi-lo.", retryable: false);
    }

    public static function noRecipients(): self
    {
        return new self('Nenhum destinatário tem acesso ao deck publicado. Revise os destinatários do agendamento.', retryable: false);
    }

    public static function exportFailed(ExportFailed $exception): self
    {
        return new self($exception->getMessage(), $exception->retryable, $exception);
    }

    public static function mailFailed(Throwable $previous): self
    {
        return new self('O e-mail da plataforma não enviou a entrega. Tente reenviar em alguns minutos.', retryable: true, previous: $previous);
    }

    public static function unexpected(): self
    {
        return new self('A entrega falhou por um erro inesperado. Tente reenviar em alguns minutos.', retryable: true);
    }

    public static function timedOut(): self
    {
        return new self('A entrega passou do tempo limite e foi interrompida. Use "Enviar agora" para mandar de novo.', retryable: false);
    }

    public static function lost(): self
    {
        return new self('A entrega se perdeu no caminho. Use "Enviar agora" para mandar de novo.', retryable: false);
    }
}
