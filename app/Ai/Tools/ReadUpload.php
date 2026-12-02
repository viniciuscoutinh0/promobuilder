<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Enums\FileKind;
use App\Models\Project;
use App\Queries\Files\ProjectFileByNameQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Reads the text extracted from a file the person uploaded to the project (docs/design.md,
 * "Arquivos do projeto"; ADR 0007), whole or one section: a page, a slide or a sheet.
 */
final readonly class ReadUpload implements Tool
{
    /**
     * Text returned in one call; a longer file is read section by section.
     */
    private const int MAX_CHARS = 30_000;

    public function __construct(private Project $project) {}

    public function name(): string
    {
        return 'read_upload';
    }

    public function description(): string
    {
        return 'Read the text of a file the person uploaded to the project (listed under "Uploaded files"). '
            .'Pass section to read one page ("Página 3"), slide ("Slide 2") or sheet ("Aba: Lojas") of a long file.';
    }

    public function handle(Request $request): string
    {
        $name = (string) $request['name'];
        $file = app(ProjectFileByNameQuery::class)->handle($this->project, $name);

        if ($file === null) {
            return self::notUploaded($name);
        }

        if ($file->status->isProcessing()) {
            return "Error: {$file->name} is still being read. Try again in a moment.";
        }

        if ($file->status->isFailed()) {
            return "Error: {$file->name} could not be read ({$file->error}). Ask the person to upload it again or in another format.";
        }

        if ($file->content === null) {
            return $file->kind === FileKind::Image
                ? "{$file->name} is an image ({$file->summary}). You see images attached to the current request; ask the person to attach it to the request if you need to look at it."
                : "{$file->name} has no text ({$file->summary}). Ask the person to attach it to the request so you can see its pages.";
        }

        $text = $this->section($file->content, trim((string) ($request['section'] ?? '')));

        if ($text === null) {
            return "Error: {$file->name} has no section \"{$request['section']}\". Read it without section to see its sections.";
        }

        return mb_strlen($text) <= self::MAX_CHARS
            ? $text
            : mb_substr($text, 0, self::MAX_CHARS)."\n\n[Cut at ".self::MAX_CHARS.' characters: read one section at a time.]';
    }

    /**
     * The answer of the upload tools for a name that is not a project file (also copy_upload_to_app).
     */
    public static function notUploaded(string $name): string
    {
        return "Error: {$name} is not among the uploaded files (it was removed, or never uploaded). Check the list of uploaded files.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The uploaded file name, e.g. Metas.xlsx.')->required(),
            'section' => $schema->string()->description('Optional: one section to read, as titled in the file text, e.g. "Página 2", "Slide 3" or "Aba: Lojas".'),
        ];
    }

    /**
     * The part of the text under a "## <section>" heading, up to the next one; all of it without a section.
     */
    private function section(string $content, string $section): ?string
    {
        if ($section === '') {
            return $content;
        }

        $parts = preg_split('/^(?=## )/m', $content) ?: [];

        foreach ($parts as $part) {
            if (str_starts_with(mb_strtolower($part), '## '.mb_strtolower($section))) {
                return trim($part);
            }
        }

        return null;
    }
}
