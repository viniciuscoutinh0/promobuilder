<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Exceptions\Agent\ToolFailed;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

final readonly class ReadFile implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'read_file';

    public function __construct(private Project $project, private ProjectWorkspace $workspace) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return 'Lendo '.($arguments['path'] ?? '');
    }

    public function description(): string
    {
        return 'Read the full contents of a project file. Always read a file before changing it.';
    }

    private function run(Request $request): string
    {
        $contents = $this->workspace->readExcerpt($this->project, (string) $request['path']);

        // Images and other binary files are not text: sent to the model, they break the request.
        return mb_check_encoding($contents, 'UTF-8')
            ? $contents
            : throw ToolFailed::because($request['path'].' is a binary file (image or other) and cannot be read as text.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('File path relative to the project root, e.g. src/App.tsx.')->required(),
        ];
    }
}
