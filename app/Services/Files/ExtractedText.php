<?php

declare(strict_types=1);

namespace App\Services\Files;

/**
 * The section format of a project file's extracted text (ADR 0007): each page, slide or sheet starts
 * with a "## " heading. FileTextExtractor writes it; read_upload and search_uploads read it, and the
 * agent names a section by its heading. Changing a heading here changes all of them.
 */
final readonly class ExtractedText
{
    private const string HEADING = '## ';

    public static function sheet(string $title): string
    {
        return 'Aba: '.$title;
    }

    public static function slide(int $number): string
    {
        return 'Slide '.$number;
    }

    public static function page(int $number): string
    {
        return 'Página '.$number;
    }

    /**
     * Section names as the agent passes them, for the tools' descriptions: "Página 3", "Slide 2", "Aba: Lojas".
     */
    public static function examples(): string
    {
        return '"'.self::page(3).'", "'.self::slide(2).'" or "'.self::sheet('Lojas').'"';
    }

    /**
     * A section: its heading line, a blank line, then its body.
     */
    public static function section(string $name, string $body): string
    {
        return self::HEADING.$name."\n\n".$body;
    }

    /**
     * A markdown heading of a Word document: level 2 starts a section like a page does.
     */
    public static function heading(int $level, string $text): string
    {
        return str_repeat('#', $level).' '.$text;
    }

    /**
     * The part of the text under the section whose name starts with `$name` (case-insensitive), up to
     * the next section; null when there is none.
     */
    public static function find(string $content, string $name): ?string
    {
        foreach (preg_split('/^(?='.preg_quote(self::HEADING, '/').')/m', $content) ?: [] as $part) {
            if (str_starts_with(mb_strtolower($part), self::HEADING.mb_strtolower($name))) {
                return trim($part);
            }
        }

        return null;
    }

    /**
     * Each line of the text with the name of the section it sits in ('' before the first heading).
     *
     * @return iterable<int, array{section: string, line: string}>
     */
    public static function lines(string $content): iterable
    {
        $section = '';

        foreach (explode("\n", $content) as $line) {
            if (str_starts_with($line, self::HEADING)) {
                $section = mb_substr($line, mb_strlen(self::HEADING));
            }

            yield ['section' => $section, 'line' => $line];
        }
    }
}
