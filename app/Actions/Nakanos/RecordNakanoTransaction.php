<?php

declare(strict_types=1);

namespace App\Actions\Nakanos;

use App\Enums\NakanoTransactionKind;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moves a person's balance and keeps the movement, together: the balance is always the sum of them.
 */
final readonly class RecordNakanoTransaction
{
    public function handle(User $user, int $amount, NakanoTransactionKind $kind, ?Message $answer = null, ?User $createdBy = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($user, $amount, $kind, $answer, $createdBy, $reason): void {
            $user->nakanoTransactions()->create([
                'amount' => $amount,
                'kind' => $kind,
                'message_id' => $answer?->id,
                'created_by' => $createdBy?->id,
                'reason' => $reason,
            ]);
            $user->increment('nakanos', $amount);
        });
    }
}
