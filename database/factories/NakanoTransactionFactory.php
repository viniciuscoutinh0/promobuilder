<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\NakanoTransactionKind;
use App\Models\NakanoTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NakanoTransaction>
 */
final class NakanoTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'amount' => 100,
            'kind' => NakanoTransactionKind::TopUp,
        ];
    }
}
