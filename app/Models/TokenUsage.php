<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TokenUsageFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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
     * The row of today, the day a quota counts.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function today(Builder $query): void
    {
        $query->whereDate('date', now()->toDateString());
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
