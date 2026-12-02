<?php

declare(strict_types=1);

namespace App\Ai\Skills;

use App\Exceptions\Agent\MalformedSkillMarkdown;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * A SKILL.md: a YAML frontmatter with name and description, then the instructions.
 * Shared by platform skills (files) and catalog skills (uploaded .zip).
 */
final readonly class SkillMarkdown
{
    private const string FRONTMATTER = '/\A---\R(.*?)\R---\R(.*)\z/s';

    /**
     * @return array{name: string, description: string, title: ?string, body: string}
     *
     * @throws MalformedSkillMarkdown
     */
    public function parse(string $contents): array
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
        $title = $meta['title'] ?? null;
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

        return [
            'name' => trim($name),
            'description' => trim($description),
            'title' => is_string($title) && trim($title) !== '' ? trim($title) : null,
            'body' => $body,
        ];
    }
}
