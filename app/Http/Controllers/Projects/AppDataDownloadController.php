<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Actions\AppData\RecordAppDataAudit;
use App\Data\AppData\AppRowFilterData;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Queries\AppData\BrowseAppTableQuery;
use App\Services\AppData\AppDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files of the "Banco" panel, streamed straight to the browser: a Livewire download would buffer
 * them in memory and inside the JSON response (the .sqlite can reach hundreds of MB).
 */
final class AppDataDownloadController extends Controller
{
    public function database(Request $request, Project $project, string $environment, AppDatabase $databases, RecordAppDataAudit $audit): BinaryFileResponse
    {
        $env = AppEnvironment::tryFrom($environment) ?? abort(404);
        Gate::authorize('viewAppData', [$project, $env]);
        Gate::authorize('downloadAppData', $project);

        abort_unless($databases->exists($project, $env), 404);

        $copy = storage_path('app/private/database-downloads/'.bin2hex(random_bytes(8)).'.sqlite');

        try {
            $databases->copyTo($project, $env, $copy);
        } catch (\Throwable $exception) {
            // Sent files are deleted after sending; a failed copy must not stay behind either.
            @unlink($copy);

            throw $exception;
        }

        $this->auditAdminRead($request, $project, $env, AppDataAuditAction::Download, null, $audit);

        return response()->download($copy, "{$project->slug}-{$env->value}.sqlite")->deleteFileAfterSend();
    }

    /**
     * Signed URL from the panel: the filter and columns were validated there against the schema.
     */
    public function csv(Request $request, Project $project, string $environment, string $table, BrowseAppTableQuery $query, RecordAppDataAudit $audit): StreamedResponse
    {
        $env = AppEnvironment::tryFrom($environment) ?? abort(404);
        Gate::authorize('viewAppData', [$project, $env]);

        $where = json_decode((string) $request->query('where', '{}'), true);

        // The link is signed, so this only guards against links built by older code.
        abort_unless(is_array($where) && $this->validWhere($where), 404);

        $columns = array_values(array_filter(explode(',', (string) $request->query('columns', ''))));
        $filter = new AppRowFilterData(
            where: $where,
            orderBy: (string) $request->query('orderBy', 'id'),
            direction: $request->query('order') === 'desc' ? 'desc' : 'asc',
        );

        try {
            $rows = $query->cursor($project, $env, $table, $filter);
            $rows->current();
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        $this->auditAdminRead($request, $project, $env, AppDataAuditAction::Export, $table, $audit);

        return response()->streamDownload(function () use ($rows, $columns): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $columns, escape: '');

            foreach ($rows as $row) {
                fputcsv($output, array_map(fn (string $column): mixed => self::cell($row[$column] ?? null), $columns), escape: '');
            }

            fclose($output);
        }, "{$table}-{$env->value}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Admins read production data without answering for it: each copy is recorded.
     */
    private function auditAdminRead(Request $request, Project $project, AppEnvironment $environment, AppDataAuditAction $action, ?string $table, RecordAppDataAudit $audit): void
    {
        $user = $request->user();

        if ($environment === AppEnvironment::Production && $user->is_admin && $user->cannot('editAppData', [$project, AppEnvironment::Production])) {
            $audit->handle($project, $user, $environment, $action, $table);
        }
    }

    /**
     * @param  array<mixed>  $where
     */
    private function validWhere(array $where): bool
    {
        foreach ($where as $column => $condition) {
            if (! is_string($column) || (is_array($condition) && array_diff(array_keys($condition), AppRowFilterData::OPERATORS) !== [])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Text written by app users may start like a spreadsheet formula ("=HYPERLINK(...)"): prefixed with
     * an apostrophe so Excel shows it as text instead of running it.
     */
    private static function cell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
