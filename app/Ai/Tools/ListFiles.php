<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

final readonly class ListFiles implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'list_files';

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
        return 'List every file path in the project.';
    }

    private function run(Request $request): string
    {
        return implode("\n", $this->workspace->listFiles($this->project));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
