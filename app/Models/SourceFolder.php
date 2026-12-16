<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GrantableKind;
use Database\Factories\SourceFolderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A folder of datasets or of named queries. Sources name their folder in their `folder` column.
 */
final class SourceFolder extends Model
{
    /** @use HasFactory<SourceFolderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => GrantableKind::class];
    }
}
