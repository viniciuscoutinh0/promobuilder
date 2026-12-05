<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

final readonly class DeleteFile implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'delete_file';

    public function __construct(private Project $project, private ProjectWorkspace $workspace) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return 'Removendo '.($arguments['path'] ?? '');
    }

    public function description(): string
    {
        return 'Delete a project file that is no longer used.';
    }

    private function run(Request $request): string
    {
        $path = (string) $request['path'];

        $this->workspace->deleteFile($this->project, $path);

        return "Deleted {$path}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('File path relative to the project root.')->required(),
        ];
    }
}
