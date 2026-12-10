<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DeckDeliveryStatus;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeckDelivery>
 */
final class DeckDeliveryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'deck_schedule_id' => DeckSchedule::factory(),
            'status' => DeckDeliveryStatus::Pending,
            'attempts' => 0,
        ];
    }
}
