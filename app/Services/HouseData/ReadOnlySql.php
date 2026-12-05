<?php

declare(strict_types=1);

namespace App\Services\HouseData;

use App\Enums\SqlReadViolation;
use App\Exceptions\HouseData\InvalidNamedQuery;

final readonly class ReadOnlySql
{
    /**
     * Name of a :placeholder, without anchors: what a named query's parameters may be called.
     */
    public const string PARAMETER = '[A-Za-z_]\w*';

    private const string FORBIDDEN = '/\b(insert|update|delete|merge|drop|alter|create|truncate|exec|execute|grant|revoke|deny|into|openrowset|opendatasource|openquery|openxml|bulk|backup|restore|shutdown|waitfor|dbcc|reconfigure|kill|use|set|declare|xp_\w+|sp_\w+)\b/i';

    /**
     * One pass, leftmost match first: a "--" inside a string stays inside the string, and a quote
     * inside a comment or a [bracketed] / "quoted" identifier never opens a string.
     */
    private const string TOKENS = "/'(?:[^']|'')*'|\"(?:[^\"]|\"\")*\"|\\[(?:[^\\]]|\\]\\])*\\]|--[^\\n]*|\\/\\*.*?\\*\\/|(?<![:\\w]):(".self::PARAMETER.')/s';

    public function assertRead(string $sql): void
    {
        $code = $this->code($sql);
        $statement = rtrim(trim($code), "; \t\n\r");

        if (preg_match('/^(select|with)\b/i', $statement) !== 1) {
            throw InvalidNamedQuery::notARead(SqlReadViolation::NotASelect);
        }

        if (str_contains($statement, ';')) {
            throw InvalidNamedQuery::notARead(SqlReadViolation::SeveralStatements);
        }

        if (preg_match(self::FORBIDDEN, $statement, $match) === 1) {
            throw InvalidNamedQuery::notARead(SqlReadViolation::ForbiddenKeyword, strtoupper($match[1]));
        }

        if (preg_match("/['\"\\[]|\\/\\*|--/", $statement) === 1) {
            throw InvalidNamedQuery::notARead(SqlReadViolation::Unterminated);
        }
    }

    /**
     * @return list<string>
     */
    public function placeholders(string $sql): array
    {
        return array_values(array_unique($this->positional($sql)['names']));
    }

    /**
     * Rewrites :name placeholders as "?" (PDO_SQLSRV rejects a repeated named parameter).
     *
     * @return array{sql: string, names: list<string>}
     */
    public function positional(string $sql): array
    {
        $names = [];

        $rewritten = (string) preg_replace_callback(self::TOKENS, function (array $match) use (&$names): string {
            if (isset($match[1]) && $match[1] !== '') {
                $names[] = $match[1];

                return '?';
            }

            return $match[0];
        }, $sql);

        return ['sql' => $rewritten, 'names' => $names];
    }

    /**
     * Rewrites :name placeholders as @name, the form sp_describe_first_result_set declares.
     */
    public function atNamed(string $sql): string
    {
        return (string) preg_replace_callback(
            self::TOKENS,
            fn (array $match): string => isset($match[1]) && $match[1] !== '' ? '@'.$match[1] : $match[0],
            $sql,
        );
    }

    private function code(string $sql): string
    {
        return (string) preg_replace_callback(
            self::TOKENS,
            fn (array $match): string => match (true) {
                isset($match[1]) && $match[1] !== '' => $match[0],
                str_starts_with($match[0], '--'), str_starts_with($match[0], '/*') => ' ',
                default => ' x ',
            },
            $sql,
        );
    }
}
