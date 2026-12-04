<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GrantableSource;
use Database\Factories\NamedQueryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * SQL written by an admin (reports, aggregations); apps call it by name with typed parameters.
 */
final class NamedQuery extends Model
{
    use GrantableSource;

    /** @use HasFactory<NamedQueryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'columns' => 'array',
            'is_active' => 'bool',
        ];
    }
}
