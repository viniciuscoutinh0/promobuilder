<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TokenUsageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TokenUsage extends Model
{
    /** @use HasFactory<TokenUsageFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'input_tokens' => 'int',
            'output_tokens' => 'int',
        ];
    }
}
