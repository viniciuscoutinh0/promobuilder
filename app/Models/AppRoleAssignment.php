<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Apps\AppRoleScopeData;
use App\Enums\AppEnvironment;
use Database\Factories\AppRoleAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A role of an app given to an email or a group, in one environment (ADR 0013).
 */
final class AppRoleAssignment extends Model
{
    /** @use HasFactory<AppRoleAssignmentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return array<string, string>|null
     */
    public function scopeValues(): ?array
    {
        return AppRoleScopeData::fromStored($this->scope)?->values;
    }

    protected function casts(): array
    {
        return [
            'environment' => AppEnvironment::class,
        ];
    }
}
