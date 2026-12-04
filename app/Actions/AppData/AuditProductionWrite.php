<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A write to an app's data made from the Banco panel. In production it never lands without its
 * audit row: the row is written first, in a platform transaction the app write must finish inside,
 * then completed with what the write produced. Elsewhere the write just runs.
 */
final readonly class AuditProductionWrite
{
    public function __construct(private RecordAppDataAudit $audit) {}

    /**
     * @template T
     *
     * @param  array<string, mixed>|null  $before
     * @param  callable(): T  $write
     * @param  callable(T): ?array{row_id?: int, after?: array<string, mixed>}  $outcome  What to add to the
     *                                                                                    audit row; null when the write changed nothing, so no audit is kept.
     * @return T
     */
    public function handle(
        Project $project,
        User $user,
        AppEnvironment $environment,
        AppDataAuditAction $action,
        string $table,
        ?int $rowId,
        ?array $before,
        callable $write,
        callable $outcome,
    ): mixed {
        if ($environment !== AppEnvironment::Production) {
            return $write();
        }

        DB::beginTransaction();

        try {
            $audit = $this->audit->handle($project, $user, $environment, $action, $table, $rowId, $before);
            $result = $write();
            $changes = $outcome($result);

            if ($changes === null) {
                DB::rollBack();

                return $result;
            }

            if ($changes !== []) {
                $audit->update($changes);
            }

            DB::commit();

            return $result;
        } catch (\Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
