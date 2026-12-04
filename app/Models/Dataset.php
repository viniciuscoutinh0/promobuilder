<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GrantableSource;
use Database\Factories\DatasetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A table or view of a house database exposed to apps, limited to the columns the admin chose.
 */
final class Dataset extends Model
{
    use GrantableSource;

    /** @use HasFactory<DatasetFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'columns' => 'array',
            'is_active' => 'bool',
        ];
    }
}
