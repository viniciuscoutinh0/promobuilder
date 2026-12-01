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
            return $this->workspace->readExcerpt($this->project, (string) $request['path']);
        } catch (WorkspaceException $exception) {
            return 'Error: '.$exception->getMessage();
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('File path relative to the project root, e.g. src/App.tsx.')->required(),
        ];
    }
}
