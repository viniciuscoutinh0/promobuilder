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

    public function type(): FileType
    {
        return FileType::from($this->extension);
    }

    /**
     * Derived from the extension, which is what the row stores.
     *
     * @return Attribute<FileKind, never>
     */
    protected function kind(): Attribute
    {
        return Attribute::get(fn (): FileKind => $this->type()->kind());
    }

    /**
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
            'status' => ProjectFileStatus::class,
            'size' => 'int',
            // Not a column: present only when a query selects it (strict mode throws otherwise).
            'has_text' => 'bool',
        ];
    }
}
