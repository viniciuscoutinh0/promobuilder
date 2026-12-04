<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FileKind;
use App\Enums\FileType;
use App\Enums\ProjectFileStatus;
use App\Services\Files\ProjectFileStorage;
use Database\Factories\ProjectFileFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file uploaded to a project (docs/design.md, "Arquivos do projeto"; ADR 0007).
 */
final class ProjectFile extends Model
{
    /** @use HasFactory<ProjectFileFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * What the extension means: its kind, how it is read and where it may go.
     */
    public function type(): FileType
    {
        return FileType::from($this->extension);
    }

    /**
     * The original's absolute path, for readers that need a local file (ProjectFileStorage).
     *
     * @return Attribute<string, never>
     */
    protected function localPath(): Attribute
    {
        return Attribute::get(fn (): string => app(ProjectFileStorage::class)->localPath($this->path));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => FileKind::class,
            'status' => ProjectFileStatus::class,
            'size' => 'int',
            // Selected only by ProjectFilesByIdsQuery; reading it elsewhere throws (strict mode).
            'has_text' => 'bool',
        ];
    }
}
