<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use Database\Factories\AppDataAuditFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AppDataAudit extends Model
{
    /** @use HasFactory<AppDataAuditFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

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
            'environment' => AppEnvironment::class,
            'action' => AppDataAuditAction::class,
            'row_id' => 'int',
            'before' => 'array',
            'after' => 'array',
        ];
    }
}
