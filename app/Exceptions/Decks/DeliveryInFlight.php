<?php

declare(strict_types=1);

namespace App\Exceptions\Decks;

use RuntimeException;

/**
 * A schedule already has a delivery on its way: "Enviar agora" waits for it.
 */
final class DeliveryInFlight extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Já há uma entrega deste agendamento a caminho. Espere ela terminar.');
    }
}
