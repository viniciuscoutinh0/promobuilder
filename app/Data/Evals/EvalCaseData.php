<?php

declare(strict_types=1);

namespace App\Data\Evals;

use App\Enums\ProjectKind;
use App\Enums\ProjectSection;
use App\Exceptions\Evals\InvalidEvalCase;

/**
 * One eval case: prompts sent in order to a new project, and what the result must contain.
 */
final readonly class EvalCaseData
{
    /**
     * @param  list<string>  $prompts
     * @param  list<string>  $datasets  Names of datasets the project gets approved access to.
     * @param  list<string>  $expectFiles  Path patterns (fnmatch) that must match a file of the project.
     * @param  list<string>  $expectContains  Texts that must appear in some file under src/.
     * @param  list<string>  $files
     * @param  list<string>  $skills  Names of catalog skills turned on in the project.
     * @param  list<string>  $expectConfig  Texts that must appear in app.config.json.
     * @param  list<string>  $expectAbsent  Regular expressions no file under src/ may match.
     */
    public function __construct(
        public string $slug,
        public string $name,
        public array $prompts,
        /** The kind of project the case creates (ADR 0014); an app when the case names none. */
        public ProjectKind $kind,
        public array $datasets = [],
        public array $expectFiles = [],
        public array $expectContains = [],
        /** The first prompt goes in the planning mode (interview, SPEC.md, then "Gerar app"). */
        public bool $plan = false,
        /** Files (relative to the cases folder) uploaded to the project and attached to the first prompt. */
        public array $files = [],
        public array $skills = [],
        /** The project starts with its emails on (ADR 0012). */
        public bool $emails = false,
        public array $expectConfig = [],
        public array $expectAbsent = [],
    ) {}

    public static function fromArray(string $slug, mixed $data): self
    {
        if (! is_array($data)) {
            throw InvalidEvalCase::for($slug, 'the file must hold a mapping.');
        }

        $name = $data['name'] ?? null;
        if (! is_string($name) || trim($name) === '') {
            throw InvalidEvalCase::for($slug, '"name" must be a text.');
        }

        $prompts = self::texts($slug, 'prompts', $data['prompts'] ?? null);
        if ($prompts === []) {
            throw InvalidEvalCase::for($slug, '"prompts" needs at least one prompt.');
        }

        $expect = $data['expect'] ?? [];
        if (! is_array($expect)) {
            throw InvalidEvalCase::for($slug, '"expect" must be a mapping.');
        }

        $kind = ProjectKind::tryFrom(is_string($data['kind'] ?? null) ? $data['kind'] : '');
        if (array_key_exists('kind', $data) && $kind === null) {
            throw InvalidEvalCase::for($slug, '"kind" must be one of: '.implode(', ', array_column(ProjectKind::cases(), 'value')).'.');
        }
        $kind ??= ProjectKind::App;

        $emails = ($data['emails'] ?? false) === true;
        if ($emails && ! $kind->serves(ProjectSection::Emails)) {
            throw InvalidEvalCase::for($slug, "\"emails\" is not available for a {$kind->value} project.");
        }

        return new self(
            $slug,
            $name,
            $prompts,
            $kind,
            self::texts($slug, 'datasets', $data['datasets'] ?? []),
            self::texts($slug, 'expect.files', $expect['files'] ?? []),
            self::texts($slug, 'expect.contains', $expect['contains'] ?? []),
            ($data['plan'] ?? false) === true,
            self::texts($slug, 'files', $data['files'] ?? []),
            self::texts($slug, 'skills', $data['skills'] ?? []),
            $emails,
            self::texts($slug, 'expect.config', $expect['config'] ?? []),
            self::patterns($slug, self::texts($slug, 'expect.absent', $expect['absent'] ?? [])),
        );
    }

    /**
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private static function patterns(string $slug, array $patterns): array
    {
        foreach ($patterns as $pattern) {
            if (@preg_match($pattern, '') === false) {
                throw InvalidEvalCase::for($slug, "\"expect.absent\" has an invalid regular expression: {$pattern}.");
            }
        }

        return $patterns;
    }

    /**
     * @return list<string>
     */
    private static function texts(string $slug, string $key, mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw InvalidEvalCase::for($slug, "\"{$key}\" must be a list.");
        }

        foreach ($value as $item) {
            if (! is_string($item) || trim($item) === '') {
                throw InvalidEvalCase::for($slug, "every item of \"{$key}\" must be a text.");
            }
        }

        return $value;
    }
}
