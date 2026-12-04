<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Exceptions\Agent\ToolFailed;
use App\Models\Project;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

final readonly class WriteFile implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'write_file';

    /**
     * @param  string|null  $onlyPath  The one file this tool may write (planning mode: SPEC.md).
     */
    public function __construct(private Project $project, private ProjectWorkspace $workspace, private ?string $onlyPath = null) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return 'Editando '.($arguments['path'] ?? '');
    }

    public function description(): string
    {
        return 'Create or overwrite a project file with its complete new contents. Never send partial files.';
    }

    private function run(Request $request): string
    {
        $path = (string) $request['path'];

        if ($this->onlyPath !== null && ltrim($path, '/') !== $this->onlyPath) {
            throw ToolFailed::because("in the planning mode you write only {$this->onlyPath}. Do not write code until the person asks to build the app.");
        }

        $this->workspace->writeFile($this->project, $path, (string) $request['content']);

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
