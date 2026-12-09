<?php

declare(strict_types=1);

namespace App\Services\Skills;

use App\Data\Skills\SkillMarkdownData;
use App\Enums\ProjectKind;
use App\Exceptions\Skills\MalformedSkillMarkdown;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * A SKILL.md: a YAML frontmatter with name, description and optionally the kinds of project it
 * serves (`types: [app, deck]`, ADR 0014), then the instructions.
 */
final readonly class SkillMarkdown
{
    private const string FRONTMATTER = '/\A---\R(.*?)\R---\R(.*)\z/s';

    /**
     * @throws MalformedSkillMarkdown
     */
    public function parse(string $contents): SkillMarkdownData
    {
        if (! preg_match(self::FRONTMATTER, $contents, $parts)) {
            throw MalformedSkillMarkdown::because('SKILL.md must start with a --- frontmatter block.');
        }

        try {
            $meta = Yaml::parse($parts[1]);
        } catch (ParseException $exception) {
            throw MalformedSkillMarkdown::because($exception->getMessage());
        }

        $meta = is_array($meta) ? $meta : [];
        $name = $meta['name'] ?? null;
        $description = $meta['description'] ?? null;
        $body = trim($parts[2]);

        if (! is_string($name) || trim($name) === '') {
            throw MalformedSkillMarkdown::because('"name" is required.');
        }
        if (! is_string($description) || trim($description) === '') {
            throw MalformedSkillMarkdown::because('"description" is required.');
        }
        if ($body === '') {
            throw MalformedSkillMarkdown::because('the body is empty.');
        }

        return new SkillMarkdownData(trim($name), trim($description), $body, $this->types($meta['types'] ?? null));
    }

    /**
     * @return list<ProjectKind>
     *
     * @throws MalformedSkillMarkdown
     */
    private function types(mixed $types): array
    {
        if ($types === null) {
            return [ProjectKind::App];
        }

        if (! is_array($types) || ! array_is_list($types) || $types === []) {
            throw MalformedSkillMarkdown::because('"types" must be a list of project kinds, e.g. [app, deck].');
        }

        return array_map(
            fn (mixed $type): ProjectKind => (is_string($type) ? ProjectKind::tryFrom($type) : null)
                ?? throw MalformedSkillMarkdown::because('"types" may only name '.implode(', ', array_column(ProjectKind::cases(), 'value')).'.'),
            $types,
        );
    }
}
