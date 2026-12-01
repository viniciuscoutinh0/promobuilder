<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use Database\Factories\VersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Version extends Model
{
    /** @use HasFactory<VersionFactory> */
    use HasFactory;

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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'int',
            'autofix_attempt' => 'int',
            'source' => VersionSource::class,
            'build_status' => BuildStatus::class,
            'built_at' => 'datetime',
            'app_config' => 'array',
            'app_migrations' => 'array',
        ];
    }
}
