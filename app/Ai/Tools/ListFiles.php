<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

final readonly class ListFiles implements Tool
{
    public function __construct(private Project $project, private ProjectWorkspace $workspace) {}

    public function name(): string
    {
        return 'list_files';
    }

    public function description(): string
    {
        return 'List every file path in the project.';
    }

    public function handle(Request $request): string
    {
        return implode("\n", $this->workspace->listFiles($this->project));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
