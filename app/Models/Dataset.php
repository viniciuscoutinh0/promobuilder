<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GrantableSource;
use Database\Factories\DatasetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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
            'is_restricted' => 'bool',
            'is_global' => 'bool',
        ];
    }
}
