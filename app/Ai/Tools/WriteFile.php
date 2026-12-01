<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Exceptions\Workspace\WorkspaceException;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final readonly class WriteFile implements Tool
{
    /**
     * @param  string|null  $onlyPath  The one file this tool may write (planning mode: SPEC.md).
     */
    public function __construct(private Project $project, private ProjectWorkspace $workspace, private ?string $onlyPath = null) {}

    public function name(): string
    {
        return 'write_file';
    }

    public function description(): string
    {
        return 'Create or overwrite a project file with its complete new contents. Never send partial files.';
    }

    public function handle(Request $request): string
    {
        $path = (string) $request['path'];

        if ($this->onlyPath !== null && ltrim($path, '/') !== $this->onlyPath) {
            return "Error: in the planning mode you write only {$this->onlyPath}. Do not write code until the person asks to build the app.";
        }

        try {
            $this->workspace->writeFile($this->project, $path, (string) $request['content']);
        } catch (WorkspaceException $exception) {
            return 'Error: '.$exception->getMessage();
        }

        return "Wrote {$path}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('File path relative to the project root, e.g. src/pages/About.tsx.')->required(),
            'content' => $schema->string()->description('The complete file contents.')->required(),
        ];
    }
}
