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
use App\Services\Routines\RoutinePlaceholders;
use App\Services\Routines\RoutineReader;
use App\Services\Routines\RowsCsv;
use PDOException;
use Throwable;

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
        private RoutinePlaceholders $placeholders,
        private RowsCsv $csv,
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
        } catch (Throwable $exception) {
            // Not a refusal the routine can fix: reported, and still recorded so the owner hears of it.
            report($exception);
            $run->status = RoutineRunStatus::Failed;
            $run->error = 'The run stopped on an unexpected error. Try again; if it repeats, tell the Builder team.';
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
            $data = array_map(fn (mixed $value): mixed => $this->placeholders->fill($value, $rows, $row), $values);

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

        // No rows, no columns to name: a routine that runs always sends no empty file.
        $files = isset($email['attachRows']) && $rows !== [] ? [['filename' => (string) $email['attachRows'], 'contents' => $this->csv->from($rows)]] : [];
        $refusal = $this->attachments->refusal($files);
        if ($refusal !== null) {
            throw RoutineFailed::because($refusal);
        }

        /** @var array<string, mixed> $vars */
        $vars = $email['vars'] ?? [];

        $this->sendEmail->handle($context, new AppEmailRequestData(
            template: (string) $email['template'],
            to: $to,
            vars: array_map(fn (mixed $value): mixed => $this->placeholders->fill($value, $rows), $vars),
            attachments: $files,
        ), fromRoutine: true);
    }
}
