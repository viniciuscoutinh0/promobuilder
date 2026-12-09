<?php

declare(strict_types=1);

namespace App\Exceptions\Decks;

use RuntimeException;

/**
 * A delivery could not go out. The message is for the schedule's owner and the history.
 */
final class DeliveryFailed extends RuntimeException
{
    public static function notPublished(): self
    {
        return new self('A apresentação não tem versão publicada. Publique o deck para as entregas voltarem a sair.');
    }

    public static function ownerLostAccess(string $owner): self
    {
        return new self("{$owner} não tem mais acesso ao deck publicado. Alguém com acesso precisa salvar o agendamento para assumi-lo.");
    }

    public static function noRecipients(): self
    {
        return new self('Nenhum destinatário tem acesso ao deck publicado. Revise os destinatários do agendamento.');
    }

    public static function mailFailed(): self
    {
        return new self('O e-mail da plataforma não enviou a entrega. Tente reenviar em alguns minutos.');
    }
}
