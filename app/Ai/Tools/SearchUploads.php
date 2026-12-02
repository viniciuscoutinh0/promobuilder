<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Project;
use App\Queries\Files\SearchProjectFilesQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Searches the text of the uploaded files by word (ADR 0007: no embeddings) and returns the lines
 * that mention it, with the file and section they come from.
 */
final readonly class SearchUploads implements Tool
{
    private const int MAX_MATCHES = 20;

    public function __construct(private Project $project) {}

    public function name(): string
    {
        return 'search_uploads';
    }

    public function description(): string
    {
        return 'Search the text of every file the person uploaded for a word or phrase (case-insensitive). '
            .'Returns the matching lines with their file and section; then read_upload the section you need.';
    }

    public function handle(Request $request): string
    {
        $term = trim((string) $request['query']);

        if (mb_strlen($term) < 2) {
            return 'Error: search for at least 2 characters.';
        }

        $matches = [];

        foreach (app(SearchProjectFilesQuery::class)->handle($this->project, $term) as $file) {
            $section = '';

            foreach (explode("\n", (string) $file->content) as $line) {
                if (str_starts_with($line, '## ')) {
                    $section = mb_substr($line, 3);
                }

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
