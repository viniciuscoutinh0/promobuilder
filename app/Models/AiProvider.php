<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiDriver;
use Database\Factories\AiProviderFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An AI provider account the agent can call (ADR 0009).
 */
#[Hidden(['api_key'])]
final class AiProvider extends Model
{
    /** @use HasFactory<AiProviderFactory> */
    use HasFactory;

    /**
     * The name the provider is registered under in laravel/ai: never one of its built-in names.
     */
    public function sdkName(): string
    {
        return "promobuilder-provider-{$this->id}";
    }

    /**
     * @return HasMany<AiModel, $this>
     */
    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * The last four characters of the key, to tell keys apart without showing them.
     *
     * @return Attribute<string|null, never>
     */
    protected function keyHint(): Attribute
    {
        return Attribute::get(fn (): ?string => filled($this->api_key) ? mb_substr((string) $this->api_key, -4) : null);
    }

    protected function casts(): array
    {
        return [
            'driver' => AiDriver::class,
            'api_key' => 'encrypted',
            'store' => 'bool',
        ];
    }
}
