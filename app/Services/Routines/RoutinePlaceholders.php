<?php

declare(strict_types=1);

namespace App\Services\Routines;

use App\Data\Schedules\ScheduleData;
use App\Exceptions\Routines\RoutineFailed;

/**
 * Fills the placeholders of a routine's values (ADR 0022): a placeholder alone keeps the type of
 * what it stands for, inside a text it becomes text.
 */
final readonly class RoutinePlaceholders
{
    /**
     * @param  list<array<string, mixed>>  $rows  the rows read
     * @param  array<string, mixed>|null  $row  the row of a per-row action
     */
    public function fill(mixed $value, array $rows, ?array $row = null): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if (preg_match('/^'.trim(RoutineCompiler::PLACEHOLDER_PATTERN, '/').'$/', $value, $match) === 1) {
            return $this->resolve($match[1], $rows, $row);
        }

        return preg_replace_callback(RoutineCompiler::PLACEHOLDER_PATTERN, function (array $match) use ($rows, $row): string {
            $resolved = $this->resolve($match[1], $rows, $row);

            return is_scalar($resolved) || $resolved === null ? (string) $resolved : (string) json_encode($resolved);
        }, $value);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>|null  $row
     */
    private function resolve(string $name, array $rows, ?array $row): mixed
    {
        $local = now()->setTimezone(ScheduleData::TIMEZONE);

        return match ($name) {
            'count' => count($rows),
            'today' => $local->toDateString(),
            'now' => $local->toIso8601String(),
            default => array_key_exists($column = substr($name, 4), $row ?? [])
                ? $row[$column]
                : throw RoutineFailed::because("{{{$name}}}: the rows read have no column \"{$column}\"."),
        };
    }
}
