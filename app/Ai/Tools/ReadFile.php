<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Exceptions\Workspace\WorkspaceException;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final readonly class ReadFile implements Tool
{
    public function __construct(private Project $project, private ProjectWorkspace $workspace) {}

    public function name(): string
    {
        return 'read_file';
    }

    public function description(): string
    {
        return 'Read the full contents of a project file. Always read a file before changing it.';
    }

    public function handle(Request $request): string
    {
        try {
            $contents = $this->workspace->readExcerpt($this->project, (string) $request['path']);
        } catch (WorkspaceException $exception) {
            return 'Error: '.$exception->getMessage();
        }

        // Images and other binary files are not text: sent to the model, they break the request.
        return mb_check_encoding($contents, 'UTF-8')
            ? $contents
            : 'Error: '.$request['path'].' is a binary file (image or other) and cannot be read as text.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('File path relative to the project root, e.g. src/App.tsx.')->required(),
        ];
    }
}
