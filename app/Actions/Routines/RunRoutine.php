<?php

declare(strict_types=1);

namespace App\Actions\Routines;

use App\Actions\Apps\CreateAppRow;
use App\Actions\Apps\Emails\SendAppEmail;
use App\Actions\Apps\ResolveAppSession;
use App\Actions\Apps\UpdateAppRow;
use App\Data\Apps\AppContextData;
use App\Data\Emails\AppEmailRequestData;
use App\Data\Routines\RoutineData;
use App\Data\Schedules\ScheduleData;
use App\Enums\AppEnvironment;
use App\Enums\RoutineAction;
use App\Enums\RoutineRunStatus;
use App\Enums\RoutineTrigger;
use App\Exceptions\AppData\AppDataException;
use App\Exceptions\Apps\AppException;
use App\Exceptions\Emails\InvalidEmailVariables;
use App\Exceptions\HouseData\HouseDataException;
use App\Exceptions\Routines\RoutineException;
use App\Exceptions\Routines\RoutineFailed;
use App\Exceptions\Routines\RoutineNotFound;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\RoutineRun;
use App\Models\User;
use App\Services\AppData\AppSchemaRules;
use App\Services\AppData\AppTableStore;
use App\Services\Emails\EmailAttachments;
use App\Services\Routines\RoutineCompiler;
use App\Services\Routines\RoutineReader;
use PDOException;

/**
 * Runs a routine of the version the environment serves, as $user: in production the project
 * owner on the published version, in the preview whoever tests it on the latest build, whose
 * emails go only to them (ADR 0022). Every run is recorded, a failed one with its reason; the
 * writes done before a failure stay.
 */
final readonly class RunRoutine
{
    public function __construct(
        private ResolveAppSession $session,
        private RoutineReader $reader,
        private AppTableStore $store,
        private SendAppEmail $sendEmail,
        private CreateAppRow $createRow,
        private UpdateAppRow $updateRow,
        private EmailAttachments $attachments,
    ) {}

    /**
     * @throws RoutineNotFound
     */
    public function handle(Project $project, string $name, AppEnvironment $environment, User $user, RoutineTrigger $trigger): RoutineRun
    {
        $host = $environment->host();
        $version = $host->servedVersion($project)->first();
        $routine = $version?->routine($name) ?? throw RoutineNotFound::named($name);

        $run = new RoutineRun([
            'project_id' => $project->id,
            'version_id' => $version->id,
            'user_id' => $user->id,
            'name' => $name,
            'environment' => $environment,
            'trigger' => $trigger,
        ]);

        try {
            $context = $this->session->forUser($host, $project, $user, $version);
            $rows = $this->reader->read($context, $routine);
            $run->rows = count($rows);

            if ($rows === [] && $routine->onlyWithRows) {
                $run->status = RoutineRunStatus::Skipped;
            } else {
                foreach ($routine->actions as $action) {
                    $this->act($context, $routine, $action, $rows);
                }
                $run->status = RoutineRunStatus::Succeeded;
            }
        } catch (RoutineException|AppException|AppDataException|HouseDataException|InvalidEmailVariables|PDOException $exception) {
            $run->status = RoutineRunStatus::Failed;
            $run->error = mb_substr($exception->getMessage(), 0, 2000);
        }

        $run->save();

        return $run;
    }

    /**
     * @param  array<string, array<string, mixed>>  $action
     * @param  list<array<string, mixed>>  $rows
     */
    private function act(AppContextData $context, RoutineData $routine, array $action, array $rows): void
    {
        $kind = RoutineAction::from((string) array_key_first($action));
        $fields = $action[$kind->value];

        if ($kind === RoutineAction::Email) {
            $this->email($context, $fields, $rows);

            return;
        }

        $table = $this->store->appTable($context, (string) $fields['table']);
        /** @var array<string, mixed> $values */
        $values = $fields['values'];
        $unknown = array_diff(array_keys($values), AppSchemaRules::editableColumns($table->schema->columnNames()));
        if ($unknown !== []) {
            throw RoutineFailed::because("{$kind->value} into \"{$table->name}\": unknown columns ".implode(', ', $unknown).'.');
        }

        foreach ($rows as $row) {
            $data = array_map(fn (mixed $value): mixed => $this->value($value, $rows, $row), $values);

            match ($kind) {
                RoutineAction::Insert => $this->createRow->handle($table, $data),
                RoutineAction::Update => $this->updateRow->handle($table, (int) $row['id'], $data),
            };
        }
    }

    /**
     * @param  array<string, mixed>  $email
     * @param  list<array<string, mixed>>  $rows
     */
    private function email(AppContextData $context, array $email, array $rows): void
    {
        /** @var list<string> $to */
        $to = $email['to'];
        $settings = MailSettings::current();
        $refused = array_values(array_filter($to, fn (string $address): bool => ! $settings->allows($address)));
        if ($refused !== []) {
            throw RoutineFailed::because('The app may only send to '.implode(', ', $settings->allowedDomains()).'; refused: '.implode(', ', $refused).'.');
        }

        $files = isset($email['attachRows']) ? [['filename' => (string) $email['attachRows'], 'contents' => $this->csv($rows)]] : [];
        $refusal = $this->attachments->refusal($files);
        if ($refusal !== null) {
            throw RoutineFailed::because($refusal);
        }

        /** @var array<string, mixed> $vars */
        $vars = $email['vars'] ?? [];

        $this->sendEmail->handle($context, new AppEmailRequestData(
            template: (string) $email['template'],
            to: $to,
            vars: array_map(fn (mixed $value): mixed => $this->value($value, $rows), $vars),
            attachments: $files,
        ));
    }

    /**
     * A value with its placeholders filled: a placeholder alone keeps the type of what it stands
     * for, inside a text it becomes text.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>|null  $row
     */
    private function value(mixed $value, array $rows, ?array $row = null): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $resolve = function (string $name) use ($rows, $row): mixed {
            $local = now()->setTimezone(ScheduleData::TIMEZONE);

            return match (true) {
                $name === 'count' => count($rows),
                $name === 'today' => $local->toDateString(),
                $name === 'now' => $local->toIso8601String(),
                default => array_key_exists($column = substr($name, 4), $row ?? [])
                    ? $row[$column]
                    : throw RoutineFailed::because("{{{$name}}}: the rows read have no column \"{$column}\"."),
            };
        };

        if (preg_match('/^'.trim(RoutineCompiler::PLACEHOLDER_PATTERN, '/').'$/', $value, $match) === 1) {
            return $resolve($match[1]);
        }

        return preg_replace_callback(RoutineCompiler::PLACEHOLDER_PATTERN, fn (array $match): string => (string) $resolve($match[1]), $value);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($rows !== []) {
            fputcsv($out, array_keys($rows[0]), escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn (mixed $value): mixed => is_array($value) ? json_encode($value) : $value, $row), escape: '');
            }
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}
