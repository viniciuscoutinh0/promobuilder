<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AgentModelRole;
use Database\Factories\AiSettingsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The single row saying which model does what (ADR 0009).
 */
final class AiSettings extends Model
{
    /** @use HasFactory<AiSettingsFactory> */
    use HasFactory;

    protected $table = 'ai_settings';

    /**
     * @return BelongsTo<AiModel, $this>
     */
    public function codeModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'code_model_id');
    }

    /**
     * @return BelongsTo<AiModel, $this>
     */
    public function autofixModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'autofix_model_id');
    }

    /**
     * The settings row, or a new one before anything was configured.
     */
    public static function current(): self
    {
        return self::query()->first() ?? new self;
    }

    public function modelIdFor(AgentModelRole $role): ?int
    {
        $id = $this->getAttribute($role->column());

        return $id === null ? null : (int) $id;
    }

    /**
     * Ids of the models some role points at, each once.
     *
     * @return list<int>
     */
    public function modelIds(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (AgentModelRole $role): ?int => $this->modelIdFor($role),
            AgentModelRole::cases(),
        ))));
    }
}
