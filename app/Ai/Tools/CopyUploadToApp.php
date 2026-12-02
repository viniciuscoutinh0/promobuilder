<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Enums\FileKind;
use App\Exceptions\Workspace\WorkspaceException;
use App\Models\Project;
use App\Queries\Files\ProjectFileByNameQuery;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Copies an uploaded image or PDF into the app's public/ folder, so the app shows it or lets people
 * download it (docs/design.md, "Arquivos do projeto"). The copy belongs to the code: it enters the
 * version, the build and the published app, and stays when the upload is deleted.
 */
final readonly class CopyUploadToApp implements Tool
{
    public function __construct(private Project $project, private ProjectWorkspace $workspace) {}

    public function name(): string
    {
        return 'copy_upload_to_app';
    }

    public function description(): string
    {
        return 'Copy an uploaded image (PNG, JPG, WebP, GIF; not SVG) or PDF into the app\'s public/ folder (e.g. path "images/logo.png" becomes public/images/logo.png, '
            .'served at "/images/logo.png"). Use it for files the app shows or lets people download.';
    }

    public function handle(Request $request): string
    {
        $file = app(ProjectFileByNameQuery::class)->handle($this->project, (string) $request['name']);

        if ($file === null) {
            return "Error: {$request['name']} is not among the uploaded files (arquivo removido, or never uploaded).";
        }

        if (! in_array($file->kind, [FileKind::Image, FileKind::Pdf], true)) {
            return "Error: only images and PDFs are copied into the app; read {$file->name} with read_upload or import it with import_spreadsheet.";
        }

        // An SVG is markup: served by the app, a script inside it would run on the app's domain.
        if ($file->extension === 'svg') {
            return "Error: {$file->name} is an SVG, which can carry scripts, so it is not copied into the app. Ask the person for a PNG, JPG or WebP version.";
        }

        if (! $file->status->isReady()) {
            return "Error: {$file->name} is not ready yet. Try again in a moment.";
        }

        $path = trim(str_replace('\\', '/', (string) $request['path']), '/');
        $path = str_starts_with($path, 'public/') ? substr($path, 7) : $path;

        if ($path === '' || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== $file->extension) {
            return "Error: the path must end with .{$file->extension}, e.g. images/".pathinfo($file->name, PATHINFO_FILENAME).".{$file->extension}.";
        }

        try {
            $this->workspace->copyInto($this->project, "public/{$path}", $file->localPath());
        } catch (WorkspaceException $exception) {
            return 'Error: '.$exception->getMessage();
        }

        return "Copied {$file->name} to public/{$path}. In the app, use \"/{$path}\".";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The uploaded file, e.g. logo.png.')->required(),
            'path' => $schema->string()->description('Where it goes inside public/, e.g. images/logo.png.')->required(),
        ];
    }
}
