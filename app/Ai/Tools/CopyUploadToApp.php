<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Enums\FileType;
use App\Exceptions\Agent\ToolFailed;
use App\Models\Project;
use App\Queries\Files\ProjectFileByNameQuery;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

/**
 * Copies an uploaded image or PDF into the app's public/ folder, so the app shows it or lets people
 * download it (docs/design.md, "Arquivos do projeto"). The copy belongs to the code: it enters the
 * version, the build and the published app, and stays when the upload is deleted.
 */
final readonly class CopyUploadToApp implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'copy_upload_to_app';

    /** The app's static folder: the builder leaves it out of the checks (BuilderContract::checkerSkippedDirs()). */
    public const string TARGET_DIRECTORY = 'public';

    public function __construct(private Project $project, private ProjectWorkspace $workspace) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return self::READING_FILES;
    }

    public function description(): string
    {
        return 'Copy an uploaded file ('.FileType::copyableList().'; not SVG) into the app\'s public/ folder (e.g. path "images/logo.png" becomes public/images/logo.png, '
            .'served at "/images/logo.png"). Use it for files the app shows or lets people download.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The uploaded file, e.g. logo.png.')->required(),
            'path' => $schema->string()->description('Where it goes inside public/, e.g. images/logo.png.')->required(),
        ];
    }

    private function run(Request $request): string
    {
        $file = app(ProjectFileByNameQuery::class)->handle($this->project, (string) $request['name'])
            ?? throw ToolFailed::notUploaded((string) $request['name']);

        $type = $file->type();

        // An SVG is markup: served by the app, a script inside it would run on the app's domain.
        if ($type->isMarkup()) {
            throw ToolFailed::because("{$file->name} is an SVG, which can carry scripts, so it is not copied into the app. Ask the person for a PNG, JPG or WebP version.");
        }

        if (! $type->copyableToApp()) {
            throw ToolFailed::because("only images and PDFs are copied into the app; read {$file->name} with ".ReadUpload::NAME.' or import it with '.ImportSpreadsheet::NAME.'.');
        }

        if (! $file->status->isReady()) {
            throw ToolFailed::because("{$file->name} is not ready yet. Try again in a moment.");
        }

        $path = trim(str_replace('\\', '/', (string) $request['path']), '/');
        $path = str_starts_with($path, self::TARGET_DIRECTORY.'/') ? substr($path, strlen(self::TARGET_DIRECTORY) + 1) : $path;

        if ($path === '' || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== $file->extension) {
            throw ToolFailed::because("the path must end with .{$file->extension}, e.g. images/".pathinfo($file->name, PATHINFO_FILENAME).".{$file->extension}.");
        }

        $this->workspace->copyInto($this->project, self::TARGET_DIRECTORY."/{$path}", $file->local_path);

        return "Copied {$file->name} to ".self::TARGET_DIRECTORY."/{$path}. In the app, use \"/{$path}\".";
    }
}
