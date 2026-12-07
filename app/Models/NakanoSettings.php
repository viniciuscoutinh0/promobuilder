<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\NakanoSettingsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The single row of nakano settings, created by its migration (ADR 0010).
 */
final class NakanoSettings extends Model
{
    /** @use HasFactory<NakanoSettingsFactory> */
    use HasFactory;

    protected $table = 'nakano_settings';

    public static function current(): self
    {
        return self::query()->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'initial_nakanos' => 'int',
        ];
    }
}
