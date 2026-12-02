<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FileKind;
use App\Enums\ProjectFileStatus;
use Database\Factories\ProjectFileFactory;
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
     * Where the original is on the local files disk.
     */
    public function localPath(): string
    {
        return Storage::disk(config('promobuilder.files.disk'))->path($this->path);
    }

    /**
     * Whether the model sees the file itself instead of its text: raster images, and PDFs without
     * a text layer. SVG never goes to the model (it is markup, and the provider rejects it).
     */
    public function seenAsFile(): bool
    {
        $hasText = array_key_exists('has_text', $this->attributes) ? (bool) $this->attributes['has_text'] : $this->content !== null;

        return ($this->kind === FileKind::Image && $this->extension !== 'svg')
            || ($this->kind === FileKind::Pdf && ! $hasText);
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
