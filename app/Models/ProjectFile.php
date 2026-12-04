<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FileKind;
use App\Enums\FileType;
use App\Enums\ProjectFileStatus;
use Database\Factories\ProjectFileFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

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
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * What the extension means: its kind, how it is read and where it may go.
     */
    public function type(): FileType
    {
        return FileType::from($this->extension);
    }

    /**
     * Where the original is on the local files disk (`$file->local_path`).
     *
     * @return Attribute<string, never>
     */
    protected function localPath(): Attribute
    {
        return Attribute::get(fn (): string => Storage::disk(config('promobuilder.files.disk'))->path($this->path));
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
        ];
    }
}
