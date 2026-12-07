<?php

declare(strict_types=1);

namespace App\Actions\Nakanos;

use App\Enums\NakanoTransactionKind;
use App\Models\Message;
use App\Models\User;
use Laravel\Ai\Responses\Data\TextUsage;

/**
 * Charges what an answer spent to the person who asked for it (ADR 0010).
 */
final readonly class ChargeAnswer
{
    /**
     * Fixed: changing it changes what every balance already given is worth.
     */
    private const int TOKENS_PER_NAKANO = 1000;

    public function __construct(private RecordNakanoTransaction $record) {}

    public function handle(Message $prompt, Message $answer, TextUsage $usage): void
    {
        $nakanos = (int) ceil(($usage->inputTokens + $usage->outputTokens) / self::TOKENS_PER_NAKANO);
        $user = $prompt->user_id === null ? null : User::query()->find($prompt->user_id);

        // Once per answer: a stop that lands while the answer is failing reaches here twice.
        if ($nakanos > 0 && $user !== null && ! $answer->nakanoTransactions()->exists()) {
            $this->record->handle($user, -$nakanos, NakanoTransactionKind::Answer, $answer);
        }
    }
}
