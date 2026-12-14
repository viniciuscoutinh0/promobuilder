<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SourceAccess;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NamedQuery>
 */
final class NamedQueryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'db_connection_id' => DbConnection::factory(),
            'name' => 'vendas_por_loja_'.fake()->unique()->numberBetween(1, 1_000_000),
            'label' => 'Vendas por loja',
            'description' => 'Total vendido por loja no período.',
            'sql' => 'select loja, sum(total) as total from vendas where loja = :loja group by loja',
            'parameters' => [['name' => 'loja', 'type' => 'integer', 'required' => true]],
            'is_active' => true,
            'is_restricted' => true,
            'is_global' => true,
        ];
    }

    public function access(SourceAccess $access): static
    {
        return $this->state(fn (array $attributes): array => $access->flags());
    }
}
