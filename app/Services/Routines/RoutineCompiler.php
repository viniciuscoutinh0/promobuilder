<?php

declare(strict_types=1);

namespace App\Services\Routines;

use App\Data\Emails\EmailTemplateData;
use App\Data\Routines\RoutineData;
use App\Data\Schedules\ScheduleData;
use App\Enums\EmailVariableType;
use App\Enums\Frequency;
use App\Enums\RoutineAction;
use App\Enums\RoutineSource;
use App\Exceptions\Routines\InvalidRoutine;
use App\Models\MailSettings;
use App\Services\Builder\BuilderContract;
use App\Services\Emails\EmailTemplateCompiler;
use JsonException;

/**
 * Turns the routines folder of a build into the routines frozen in its version (ADR 0022). Every
 * name a routine uses must exist in the same build: tables, app queries and email templates. The
 * company data it names goes to the approval check with the code's. The columns are checked when
 * it runs, against the database it runs on.
 */
final readonly class RoutineCompiler
{
    /** {{count}}, {{today}}, {{now}} and, in per-row actions, {{row.<column>}}. */
    public const string PLACEHOLDER_PATTERN = '/\{\{\s*(count|today|now|row\.[A-Za-z_][A-Za-z0-9_]*)\s*\}\}/';

    public const int MAX_ACTIONS = 5;

    private const int MAX_DESCRIPTION = 200;

    private const array KEYS = ['description', 'schedule', 'read', 'runWhen', 'actions'];

    /**
     * @param  array<string, string>  $files  name.json => contents
     * @param  array<string, EmailTemplateData>  $templates  the build's email templates
     * @param  list<string>  $tables  the app's tables
     * @param  list<string>  $queries  the app's db/queries
     * @return array<string, RoutineData> by name
     *
     * @throws InvalidRoutine
     */
    public function compile(array $files, array $templates, array $tables, array $queries): array
    {
        $routines = [];

        foreach ($files as $file => $json) {
            $name = (string) preg_replace('/\.json$/', '', $file);
            $path = BuilderContract::routinesDirectory()."/{$file}";

            if (preg_match(EmailTemplateCompiler::NAME_PATTERN, $name) !== 1 || strlen($name) > EmailTemplateCompiler::MAX_NAME_LENGTH) {
                throw InvalidRoutine::in($path, 'the routine name must be kebab-case (lowercase letters, digits and -), like estoque-baixo.');
            }

            $routine = $this->decode($path, $json);
            $read = $this->read($path, $routine['read'] ?? null, $tables, $queries);

            $runWhen = $routine['runWhen'] ?? 'rows';
            if (! in_array($runWhen, ['rows', 'always'], true)) {
                throw InvalidRoutine::in($path, 'runWhen must be "rows" (run the actions only when the read found rows, the default) or "always".');
            }

            $routines[$name] = new RoutineData(
                name: $name,
                description: $this->description($path, $routine['description'] ?? null),
                schedule: $this->schedule($path, $routine['schedule'] ?? null),
                read: $read,
                onlyWithRows: $runWhen === 'rows',
                actions: $this->actions($path, $routine['actions'] ?? null, $read, $templates, $tables),
            );
        }

        ksort($routines);

        return $routines;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $path, string $json): array
    {
        try {
            $routine = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidRoutine::in($path, "invalid JSON ({$exception->getMessage()}).");
        }

        if (! is_array($routine) || array_is_list($routine)) {
            throw InvalidRoutine::in($path, 'must be an object with schedule, read and actions.');
        }

        foreach (array_keys($routine) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw InvalidRoutine::in($path, "unknown key \"{$key}\"; use ".implode(', ', self::KEYS).'.');
            }
        }

        return $routine;
    }

    private function description(string $path, mixed $description): string
    {
        if ($description !== null && (! is_string($description) || mb_strlen($description) > self::MAX_DESCRIPTION)) {
            throw InvalidRoutine::in($path, 'description must be a text up to '.self::MAX_DESCRIPTION.' characters.');
        }

        return (string) $description;
    }

    private function schedule(string $path, mixed $schedule): ScheduleData
    {
        if (! is_array($schedule)) {
            throw InvalidRoutine::in($path, 'schedule must be an object like {"frequency": "daily", "time": "08:00"}.');
        }

        $frequency = Frequency::tryFrom(is_string($schedule['frequency'] ?? null) ? $schedule['frequency'] : '')
            ?? throw InvalidRoutine::in($path, 'schedule.frequency must be "daily", "weekly" or "monthly".');

        $time = $schedule['time'] ?? null;
        if (! is_string($time) || preg_match(ScheduleData::TIME_PATTERN, $time) !== 1) {
            throw InvalidRoutine::in($path, 'schedule.time must be "HH:MM" in Brasília, like "08:00".');
        }

        $weekday = $schedule['weekday'] ?? null;
        if ($frequency === Frequency::Weekly && (! is_int($weekday) || $weekday < 1 || $weekday > 7)) {
            throw InvalidRoutine::in($path, 'a weekly schedule needs schedule.weekday, 1 (Monday) to 7 (Sunday).');
        }

        $monthDay = $schedule['monthDay'] ?? null;
        if ($frequency === Frequency::Monthly && (! is_int($monthDay) || $monthDay < 1 || $monthDay > ScheduleData::LAST_MONTH_DAY)) {
            throw InvalidRoutine::in($path, 'a monthly schedule needs schedule.monthDay, 1 to '.ScheduleData::LAST_MONTH_DAY.'.');
        }

        return new ScheduleData(
            $frequency,
            $time,
            $frequency === Frequency::Weekly ? $weekday : null,
            $frequency === Frequency::Monthly ? $monthDay : null,
        );
    }

    /**
     * @param  list<string>  $tables
     * @param  list<string>  $queries
     * @return array<string, mixed>
     */
    private function read(string $path, mixed $read, array $tables, array $queries): array
    {
        $source = RoutineSource::from($this->onlyKey($path, 'read', $read, array_column(RoutineSource::cases(), 'value')));
        /** @var array<string, mixed> $read */
        $name = $read[$source->value];
        $extra = $source->takesWhere() ? 'where' : 'params';

        foreach (array_diff(array_keys($read), [$source->value, $extra]) as $key) {
            throw InvalidRoutine::in($path, "read.{$source->value} takes {$extra}, not \"{$key}\".");
        }

        if (! is_string($name) || $name === '') {
            throw InvalidRoutine::in($path, "read.{$source->value} must be a name.");
        }

        if ($source === RoutineSource::Table && ! in_array($name, $tables, true)) {
            throw InvalidRoutine::in($path, "table \"{$name}\" is not in app.config.json.");
        }

        if ($source === RoutineSource::Query && ! in_array($name, $queries, true)) {
            throw InvalidRoutine::in($path, "query \"{$name}\" is not in db/queries.");
        }

        $value = $read[$extra] ?? [];
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw InvalidRoutine::in($path, "read.{$extra} must be an object.");
        }

        // The read runs before any row exists: a placeholder here would be compared as plain text.
        if (str_contains((string) json_encode($value), '{{')) {
            throw InvalidRoutine::in($path, "read.{$extra} takes no placeholders: it is compared as written. For a date relative to today, read a db/queries query with date('now').");
        }

        if (! $source->takesWhere()) {
            foreach ($value as $param => $given) {
                if ($given !== null && ! is_scalar($given)) {
                    throw InvalidRoutine::in($path, "read.params.{$param} must be one value: text, a number, true/false or null.");
                }
            }
        }

        return [$source->value => $name, $extra => $value];
    }

    /**
     * @param  array<string, mixed>  $read
     * @param  array<string, EmailTemplateData>  $templates
     * @param  list<string>  $tables
     * @return list<array<string, array<string, mixed>>>
     */
    private function actions(string $path, mixed $actions, array $read, array $templates, array $tables): array
    {
        if (! is_array($actions) || ! array_is_list($actions) || $actions === [] || count($actions) > self::MAX_ACTIONS) {
            throw InvalidRoutine::in($path, 'actions must be a list of 1 to '.self::MAX_ACTIONS.' actions.');
        }

        $checked = [];
        foreach ($actions as $index => $action) {
            $where = "actions[{$index}]";
            $kind = RoutineAction::from($this->onlyKey($path, $where, $action, array_column(RoutineAction::cases(), 'value')));
            $fields = $action[$kind->value];

            if (! is_array($fields) || array_is_list($fields)) {
                throw InvalidRoutine::in($path, "{$where}.{$kind->value} must be an object.");
            }

            $checked[] = [$kind->value => match ($kind) {
                RoutineAction::Email => $this->email($path, "{$where}.email", $fields, $templates),
                RoutineAction::Insert => $this->write($path, "{$where}.insert", $fields, $tables),
                RoutineAction::Update => $this->update($path, "{$where}.update", $fields, $read),
            }];
        }

        return $checked;
    }

    /**
     * @param  array<string, mixed>  $email
     * @param  array<string, EmailTemplateData>  $templates
     * @return array<string, mixed>
     */
    private function email(string $path, string $where, array $email, array $templates): array
    {
        $name = $email['template'] ?? null;
        $template = is_string($name) ? ($templates[$name] ?? null) : null;
        if ($template === null) {
            throw InvalidRoutine::in($path, "{$where}: template \"".(is_string($name) ? $name : '').'" is not in emails/.');
        }

        $to = $email['to'] ?? null;
        if (! is_array($to) || ! array_is_list($to) || $to === [] || count($to) > MailSettings::MAX_RECIPIENTS) {
            throw InvalidRoutine::in($path, "{$where}.to must be a list of 1 to ".MailSettings::MAX_RECIPIENTS.' addresses.');
        }

        foreach ($to as $address) {
            if (! is_string($address) || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                throw InvalidRoutine::in($path, "{$where}.to: \"".(is_string($address) ? $address : json_encode($address)).'" is not an email address.');
            }
        }

        $vars = $email['vars'] ?? [];
        if (! is_array($vars) || ($vars !== [] && array_is_list($vars))) {
            throw InvalidRoutine::in($path, "{$where}.vars must be an object of variable => value.");
        }

        foreach ($vars as $variable => $value) {
            if (! isset($template->variables[$variable])) {
                throw InvalidRoutine::in($path, "{$where}: variable \"{$variable}\" is not declared in emails/{$template->name}.json.");
            }
            $this->checkValue($path, $where, $value, perRow: false);
            $this->checkVariable($path, $where, (string) $variable, $template->variables[$variable], $value);
        }

        $missing = array_diff(array_keys($template->variables), array_keys($vars));
        if ($missing !== []) {
            throw InvalidRoutine::in($path, "{$where}: template \"{$template->name}\" needs the variables: ".implode(', ', $missing).'.');
        }

        $csv = $email['attachRows'] ?? null;
        if ($csv !== null && (! is_string($csv) || preg_match('/^[\w\- ]{1,100}\.csv$/u', $csv) !== 1)) {
            throw InvalidRoutine::in($path, "{$where}.attachRows must be a file name ending in .csv, like produtos.csv.");
        }

        return array_filter([
            'template' => $template->name,
            'to' => array_values(array_unique(array_map(mb_strtolower(...), $to))),
            'vars' => $vars,
            'attachRows' => $csv,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $write
     * @param  list<string>  $tables
     * @return array<string, mixed>
     */
    private function write(string $path, string $where, array $write, array $tables): array
    {
        $table = $write['table'] ?? null;
        if (! is_string($table) || ! in_array($table, $tables, true)) {
            throw InvalidRoutine::in($path, "{$where}: table \"".(is_string($table) ? $table : '').'" is not in app.config.json.');
        }

        $values = $write['values'] ?? null;
        if (! is_array($values) || $values === [] || array_is_list($values)) {
            throw InvalidRoutine::in($path, "{$where}.values must be an object of column => value.");
        }

        foreach ($values as $value) {
            $this->checkValue($path, $where, $value, perRow: true);
        }

        return ['table' => $table, 'values' => $values];
    }

    /**
     * @param  array<string, mixed>  $update
     * @param  array<string, mixed>  $read
     * @return array<string, mixed>
     */
    private function update(string $path, string $where, array $update, array $read): array
    {
        // Each row read is updated by its id, so only rows of the table read have one to use.
        if (($read[RoutineSource::Table->value] ?? null) !== ($update['table'] ?? null)) {
            throw InvalidRoutine::in($path, "{$where}: update changes the rows read, so it takes only the table the routine reads (read.table).");
        }

        return $this->write($path, $where, $update, [(string) $update['table']]);
    }

    /**
     * A literal must fit the variable's type, {{count}} alone a number or a text, any other
     * placeholder a text: the email would be refused on every run otherwise.
     */
    private function checkVariable(string $path, string $where, string $variable, EmailVariableType $type, mixed $value): void
    {
        $placeholder = is_string($value) && preg_match(self::PLACEHOLDER_PATTERN, $value) === 1;
        $alone = $placeholder && preg_match('/^'.trim(self::PLACEHOLDER_PATTERN, '/').'$/', $value, $match) === 1;

        $fits = match (true) {
            $alone && $match[1] === 'count' => $type !== EmailVariableType::Url,
            $placeholder => $type === EmailVariableType::String,
            default => $type->accepts($value),
        };

        if (! $fits) {
            throw InvalidRoutine::in($path, "{$where}: variable \"{$variable}\" takes {$type->description()}.");
        }
    }

    private function checkValue(string $path, string $where, mixed $value, bool $perRow): void
    {
        if (! is_string($value)) {
            if ($value !== null && ! is_scalar($value)) {
                throw InvalidRoutine::in($path, "{$where}: values must be text, numbers, true/false or null.");
            }

            return;
        }

        preg_match_all('/\{\{.*?\}\}/s', $value, $all);
        foreach ($all[0] as $placeholder) {
            if (preg_match(self::PLACEHOLDER_PATTERN, $placeholder, $match) !== 1 || (! $perRow && str_starts_with($match[1], 'row.'))) {
                throw InvalidRoutine::in($path, "{$where}: {$placeholder} is not available here; use {{count}}, {{today}}, {{now}}"
                    .($perRow ? ' or {{row.<column>}}.' : '. Emails go once per run: attach the rows with attachRows.'));
            }
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function onlyKey(string $path, string $where, mixed $object, array $allowed): string
    {
        $keys = is_array($object) && $object !== [] && ! array_is_list($object) ? array_keys($object) : [];
        $known = array_values(array_intersect($keys, $allowed));

        if (count($known) !== 1 || ($where !== 'read' && count($keys) > 1)) {
            throw InvalidRoutine::in($path, "{$where} must have exactly one of ".implode(', ', $allowed).'.');
        }

        return (string) $known[0];
    }
}
