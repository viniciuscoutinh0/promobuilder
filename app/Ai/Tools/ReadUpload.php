<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Enums\FileKind;
use App\Exceptions\Agent\ToolFailed;
use App\Models\Project;
use App\Queries\Files\ProjectFileByNameQuery;
use App\Services\Files\ExtractedText;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

/**
 * Reads the text extracted from a file the person uploaded to the project (docs/design.md,
 * "Arquivos do projeto"; ADR 0007), whole or one section: a page, a slide or a sheet.
 */
final readonly class ReadUpload implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'read_upload';

    /**
     * Text returned in one call; a longer file is read section by section.
     */
    private const int MAX_CHARS = 30_000;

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
        return 'Read the text of a file the person uploaded to the project (listed under "Uploaded files"). '
            .'Pass section to read one page, slide or sheet of a long file, e.g. '.ExtractedText::examples().'.';
    }

    private function run(Request $request): string
    {
        $name = (string) $request['name'];
        $file = app(ProjectFileByNameQuery::class)->handle($this->project, $name);

        if ($file === null) {
            throw ToolFailed::notUploaded($name);
        }

        if ($file->status->isProcessing()) {
            throw ToolFailed::because("{$file->name} is still being read. Try again in a moment.");
        }

        if ($file->status->isFailed()) {
            throw ToolFailed::because("{$file->name} could not be read ({$file->error}). Ask the person to upload it again or in another format.");
        }

        if ($file->content === null) {
            return $file->kind === FileKind::Image
                ? "{$file->name} is an image ({$file->summary}). You see images attached to the current request; ask the person to attach it to the request if you need to look at it."
                : "{$file->name} has no text ({$file->summary}). Ask the person to attach it to the request so you can see its pages.";
        }

        $section = trim((string) ($request['section'] ?? ''));
        $text = $section === '' ? $file->content : ExtractedText::find($file->content, $section);

        if ($text === null) {
            throw ToolFailed::because("{$file->name} has no section \"{$request['section']}\". Read it without section to see its sections.");
        }

        return mb_strlen($text) <= self::MAX_CHARS
            ? $text
            : mb_substr($text, 0, self::MAX_CHARS)."\n\n[Cut at ".self::MAX_CHARS.' characters: read one section at a time.]';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The uploaded file name, e.g. Metas.xlsx.')->required(),
            'section' => $schema->string()->description('Optional: one section to read, as titled in the file text, e.g. '.ExtractedText::examples().'.'),
        ];
    }
}
