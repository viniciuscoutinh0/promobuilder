<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DbDriver;
use Database\Factories\DbConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A house database the gateway reads from, with a read-only login.
 */
#[Hidden(['password'])]
final class DbConnection extends Model
{
    /** @use HasFactory<DbConnectionFactory> */
    use HasFactory;

    /**
     * @return HasMany<Dataset, $this>
     */
    public function datasets(): HasMany
    {
        return $this->hasMany(Dataset::class);
    }

    /**
     * @return HasMany<NamedQuery, $this>
     */
    public function namedQueries(): HasMany
    {
        return $this->hasMany(NamedQuery::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'driver' => DbDriver::class,
            'port' => 'int',
            'password' => 'encrypted',
            'encrypt' => 'bool',
            'trust_server_certificate' => 'bool',
            'is_active' => 'bool',
        ];
    }
}
