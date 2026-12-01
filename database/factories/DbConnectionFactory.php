<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DbDriver;
use App\Models\DbConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DbConnection>
 */
final class DbConnectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'driver' => DbDriver::Sqlsrv,
            'host' => 'sql.internal',
            'port' => 1433,
            'database' => 'Vendas',
            'username' => 'promobuilder_ro',
            'password' => 'secret',
            'encrypt' => true,
            'trust_server_certificate' => false,
            'is_active' => true,
        ];
    }

    /**
     * A SQLite file standing in for a house database in tests.
     */
    public function sqlite(string $path): static
    {
        return $this->state(fn (array $attributes): array => [
            'driver' => DbDriver::Sqlite,
            'host' => 'localhost',
            'port' => null,
            'database' => $path,
            'username' => null,
            'password' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }
}
