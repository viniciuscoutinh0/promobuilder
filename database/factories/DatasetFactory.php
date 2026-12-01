<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Dataset;
use App\Models\DbConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dataset>
 */
final class DatasetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'db_connection_id' => DbConnection::factory(),
            'name' => 'produtos_'.fake()->unique()->numberBetween(1, 1_000_000),
            'label' => 'Produtos',
            'description' => 'Catálogo de produtos ativos.',
            'source' => 'produtos',
            'columns' => [
                ['name' => 'id', 'type' => 'integer'],
                ['name' => 'nome', 'type' => 'string'],
                ['name' => 'preco', 'type' => 'decimal'],
            ],
            'is_active' => true,
        ];
    }
}
