<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Models\TokenUsage;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class RecordTokenUsage
{
    public function handle(int $userId, int $inputTokens, int $outputTokens): void
    {
        $date = now()->toDateString();

        try {
            // Two first runs of the day may race here; the unique (user_id, date) index decides the winner.
            TokenUsage::query()->create([
                'user_id' => $userId,
                'date' => $date,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
            ]);
        } catch (UniqueConstraintViolationException) {
            TokenUsage::query()
                ->where('user_id', $userId)
                ->whereDate('date', $date)
                ->incrementEach([
                    'input_tokens' => $inputTokens,
                    'output_tokens' => $outputTokens,
                ]);
        }
    }
}
