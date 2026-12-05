<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Exceptions\Agent\ToolFailed;
use App\Models\Project;
use App\Queries\Files\SearchProjectFilesQuery;
use App\Services\Files\ExtractedText;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

/**
 * Searches the text of the uploaded files by word (ADR 0007: no embeddings) and returns the lines
 * that mention it, with the file and section they come from.
 */
final readonly class SearchUploads implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'search_uploads';

    private const int MAX_MATCHES = 20;

    public function __construct(private Project $project) {}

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
        return 'Search the text of every file the person uploaded for a word or phrase (case-insensitive). '
            .'Returns the matching lines with their file and section; then '.ReadUpload::NAME.' the section you need.';
    }

    private function run(Request $request): string
    {
        $term = trim((string) $request['query']);

        if (mb_strlen($term) < 2) {
            throw ToolFailed::because('search for at least 2 characters.');
        }

        $matches = [];

        foreach (app(SearchProjectFilesQuery::class)->handle($this->project, $term) as $file) {
            foreach (ExtractedText::lines((string) $file->content) as ['section' => $section, 'line' => $line]) {
                if (mb_stripos($line, $term) !== false) {
                    $matches[] = "{$file->name}".($section !== '' ? " > {$section}" : '').': '.mb_strimwidth(trim($line), 0, 300, '…');
                }

                if (count($matches) >= self::MAX_MATCHES) {
                    break 2;
                }
            }
        }

        return $matches === [] ? "No uploaded file mentions \"{$term}\"." : implode("\n", $matches);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Word or phrase to find, e.g. "prazo de troca".')->required(),
        ];
    }
}
