<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\AppData\AddAppRow;
use App\Actions\AppData\DeleteAppRows;
use App\Actions\AppData\RecordAdminRead;
use App\Actions\AppData\ResetPreviewDatabase;
use App\Actions\AppData\RestoreAppDatabaseSnapshot;
use App\Actions\AppData\SetAppDatabaseLimit;
use App\Actions\AppData\UpdateAppRowCell;
use App\Data\AppData\AppRowFilterData;
use App\Data\AppData\AppTableSchemaData;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Enums\FilterOperator;
use App\Exceptions\AppData\SnapshotNotFound;
use App\Exceptions\Apps\AppDatabaseBusy;
use App\Exceptions\Apps\AppDatabaseFull;
use App\Exceptions\Apps\AppException;
use App\Exceptions\Apps\AppQueryOutOfDate;
use App\Exceptions\Apps\AppRowNotFound;
use App\Exceptions\Apps\AppRowRejected;
use App\Exceptions\Apps\AppTableNotDeclared;
use App\Models\AppDataAudit;
use App\Models\Project;
use App\Queries\AppData\AppDatabaseSnapshotsQuery;
use App\Queries\AppData\BrowseAppTableQuery;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppSchemaRules;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Banco" tab: the app's tables, schema and rows per environment, with editing (audited in
 * production), CSV export, download of the .sqlite file, preview reset, production snapshots and
 * the database size cap.
 */
final class Database extends Component
{
    public const array PAGE_SIZES = [25, 50, 100];

    public const int MAX_FILTERS = 10;

    #[Locked]
    public Project $project;

    #[Locked]
    public string $environment = 'preview';

    #[Locked]
    public ?string $table = null;

    /** @var list<array{column: string, operator: string, value: string}> */
    #[Locked]
    public array $filters = [];

    #[Locked]
    public string $orderBy = 'id';

    #[Locked]
    public string $order = 'asc';

    public int $perPage = 25;

    #[Locked]
    public int $page = 1;

    /** @var list<string> */
    #[Locked]
    public array $hiddenColumns = [];

    public string $newColumn = '';

    public string $newOperator = 'eq';

    public string $newValue = '';

    public bool $showSchema = false;

    /** @var array<string, string> column => value typed in "Adicionar linha" */
    public array $newRow = [];

    /** @var list<int> */
    public array $selected = [];

    public string $limitMegabytes = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;

        $allowed = $this->allowedEnvironments();

        if ($allowed === []) {
            throw new AuthorizationException;
        }

        $this->environment = $allowed[0]->value;
        $this->table = array_key_first($this->tables);
        $this->limitMegabytes = (string) ($project->app_db_max_mb ?? '');
    }

    /**
     * Livewire updates skip mount(): re-check the environment on every later request.
     */
    public function hydrate(): void
    {
        $this->authorize('viewAppData', [$this->project, $this->environmentEnum()]);
    }

    /**
     * @return list<AppEnvironment>
     */
    #[Computed]
    public function allowedEnvironments(): array
    {
        return array_values(array_filter(
            AppEnvironment::cases(),
            fn (AppEnvironment $environment): bool => Auth::user()->can('viewAppData', [$this->project, $environment]),
        ));
    }

    /**
     * @return array<string, AppTableSchemaData>
     */
    #[Computed]
    public function tables(): array
    {
        return app(BrowseAppTableQuery::class)->tables($this->project, $this->environmentEnum());
    }

    #[Computed]
    public function schema(): ?AppTableSchemaData
    {
        return $this->table === null ? null : ($this->tables[$this->table] ?? null);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    #[Computed]
    public function rows(): array
    {
        if ($this->schema === null) {
            return ['rows' => [], 'total' => 0];
        }

        return app(BrowseAppTableQuery::class)->handle($this->project, $this->environmentEnum(), $this->schema, $this->filter());
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function visibleColumns(): array
    {
        return array_values(array_diff($this->schema?->columnNames() ?? [], $this->hiddenColumns));
    }

    #[Computed]
    public function canDownload(): bool
    {
        return Auth::user()->can('downloadAppData', $this->project);
    }

    #[Computed]
    public function canEditData(): bool
    {
        return Auth::user()->can('editAppData', [$this->project, $this->environmentEnum()]);
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function editableColumns(): array
    {
        return AppSchemaRules::editableColumns($this->schema?->columnNames() ?? []);
    }

    #[Computed]
    public function isProduction(): bool
    {
        return $this->environment === AppEnvironment::Production->value;
    }

    #[Computed]
    public function canRestore(): bool
    {
        return $this->isProduction && Auth::user()->can('restoreAppData', $this->project);
    }

    #[Computed]
    public function canLimit(): bool
    {
        return Auth::user()->can('limitAppData', $this->project);
    }

    /**
     * @return list<array{name: string, size: int, takenAt: ?CarbonImmutable}>
     */
    #[Computed]
    public function snapshots(): array
    {
        return $this->isProduction ? app(AppDatabaseSnapshotsQuery::class)->handle($this->project) : [];
    }

    /**
     * @return Collection<int, AppDataAudit>
     */
    #[Computed]
    public function audits(): Collection
    {
        return $this->isProduction
            ? $this->project->appDataAudits()->with('user:id,name')->latest('id')->limit(50)->get()
            : new Collection;
    }

    /**
     * @return array{used: int, max: int}
     */
    #[Computed]
    public function usage(): array
    {
        $databases = app(AppDatabase::class);

        return [
            'used' => $databases->size($this->project, $this->environmentEnum()),
            'max' => $databases->maxMegabytes($this->project, $this->environmentEnum()),
        ];
    }

    #[Computed]
    public function canReset(): bool
    {
        return $this->environment === AppEnvironment::Preview->value && Auth::user()->can('resetPreviewData', $this->project);
    }

    public function selectEnvironment(string $environment): void
    {
        $chosen = AppEnvironment::tryFrom($environment);

        if ($chosen === null || ! Auth::user()->can('viewAppData', [$this->project, $chosen])) {
            Flux::toast('Você não pode ver os dados deste ambiente.', variant: 'danger');

            return;
        }

        $this->environment = $chosen->value;
        $this->resetView();
        $this->table = array_key_exists((string) $this->table, $this->tables) ? $this->table : array_key_first($this->tables);
    }

    public function selectTable(string $table): void
    {
        if (! array_key_exists($table, $this->tables)) {
            return;
        }

        $this->table = $table;
        $this->resetView();
    }

    public function addRow(AddAppRow $add): void
    {
        if (! $this->editAllowed() || $this->schema === null) {
            return;
        }

        $this->validate([
            'newRow' => ['array'],
            'newRow.*' => ['nullable', 'string', 'max:10000'],
        ]);

        $values = array_intersect_key($this->newRow, array_flip($this->editableColumns));

        try {
            $add->handle($this->project, $this->environmentEnum(), $this->schema->name, Auth::user(), $values);
        } catch (AppException $exception) {
            $this->addError('newRow', $this->problem($exception));

            return;
        }

        $this->newRow = [];
        $this->afterWrite();
        Flux::modal('database-add-row')->close();
        Flux::toast('Linha adicionada.');
    }

    public function updateCell(int $id, string $column, ?string $value, UpdateAppRowCell $update): void
    {
        if (! $this->editAllowed() || $this->schema === null || ! in_array($column, $this->editableColumns, true)) {
            return;
        }

        if ($value !== null && mb_strlen($value) > 10_000) {
            Flux::toast('O valor passa de 10.000 caracteres.', variant: 'danger');

            return;
        }

        try {
            $update->handle($this->project, $this->environmentEnum(), $this->schema->name, Auth::user(), $id, $column, $value);
        } catch (AppException $exception) {
            Flux::toast($this->problem($exception), variant: 'danger');

            return;
        }

        $this->afterWrite();
    }

    public function deleteSelected(DeleteAppRows $delete): void
    {
        if (! $this->editAllowed() || $this->schema === null) {
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $this->selected), fn (int $id): bool => $id > 0)));

        if (count($ids) > DeleteAppRows::MAX_ROWS) {
            Flux::toast('Exclua no máximo '.DeleteAppRows::MAX_ROWS.' linhas por vez.', variant: 'warning');

            return;
        }

        $deleted = $delete->handle($this->project, $this->environmentEnum(), $this->schema->name, Auth::user(), $ids);

        $this->selected = [];
        $this->afterWrite();
        Flux::toast("{$deleted} linha(s) excluída(s).");
    }

    public function restoreSnapshot(string $name, RestoreAppDatabaseSnapshot $restore): void
    {
        if (! $this->canRestore) {
            Flux::toast('Só o dono do projeto restaura backups de produção.', variant: 'danger');

            return;
        }

        try {
            $restore->handle($this->project, Auth::user(), $name);
        } catch (SnapshotNotFound) {
            Flux::toast('Esse backup não existe mais.', variant: 'danger');

            return;
        } catch (\Throwable $exception) {
            // Restore runs in one transaction: production is as it was.
            report($exception);
            Flux::toast('Não foi possível restaurar o backup agora. Os dados de produção não mudaram.', variant: 'danger');

            return;
        }

        $this->resetView();
        $this->table = array_key_exists((string) $this->table, $this->tables) ? $this->table : array_key_first($this->tables);
        unset($this->snapshots, $this->audits, $this->usage);
        Flux::modal('database-backups')->close();
        Flux::toast("Backup {$name} restaurado.");
    }

    public function saveLimit(SetAppDatabaseLimit $setLimit): void
    {
        try {
            $this->authorize('limitAppData', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Só admins mudam o limite do banco.', variant: 'danger');

            return;
        }

        $this->validate(['limitMegabytes' => ['nullable', 'integer', 'min:1', 'max:102400']]);

        $setLimit->handle($this->project, Auth::user(), $this->limitMegabytes === '' ? null : (int) $this->limitMegabytes);
        $this->project->refresh();
        unset($this->usage, $this->audits);
        Flux::modal('database-limit')->close();
        Flux::toast('Limite salvo.');
    }

    public function addFilter(): void
    {
        $this->validate([
            'newColumn' => ['required', Rule::in($this->schema?->columnNames() ?? [])],
            'newOperator' => ['required', Rule::enum(FilterOperator::class)],
            'newValue' => ['nullable', 'string', 'max:500'],
        ]);

        $filter = ['column' => $this->newColumn, 'operator' => $this->newOperator, 'value' => $this->newValue];

        // One condition per column and operator: a second one replaces the first, as the badges show.
        $existing = array_search([$filter['column'], $filter['operator']], array_map(fn (array $f): array => [$f['column'], $f['operator']], $this->filters), true);

        if ($existing !== false) {
            $this->filters[$existing] = $filter;
        } elseif (count($this->filters) >= self::MAX_FILTERS) {
            $this->addError('newColumn', 'Use no máximo '.self::MAX_FILTERS.' filtros.');

            return;
        } else {
            $this->filters[] = $filter;
        }

        $this->reset('newColumn', 'newValue', 'selected');
        $this->newOperator = 'eq';
        $this->page = 1;
    }

    public function removeFilter(int $index): void
    {
        unset($this->filters[$index]);
        $this->filters = array_values($this->filters);
        $this->page = 1;
        $this->selected = [];
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, $this->schema?->columnNames() ?? [], true)) {
            return;
        }

        $this->order = $this->orderBy === $column && $this->order === 'asc' ? 'desc' : 'asc';
        $this->orderBy = $column;
        $this->page = 1;
        $this->selected = [];
    }

    public function toggleColumn(string $column): void
    {
        $this->hiddenColumns = in_array($column, $this->hiddenColumns, true)
            ? array_values(array_diff($this->hiddenColumns, [$column]))
            : [...$this->hiddenColumns, $column];
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, self::PAGE_SIZES, true) ? $this->perPage : 25;
        $this->page = 1;
        $this->selected = [];
    }

    public function nextPage(): void
    {
        if ($this->page * $this->perPage < $this->rows['total']) {
            $this->page++;
            $this->selected = [];
        }
    }

    public function previousPage(): void
    {
        $this->page = max(1, $this->page - 1);
        $this->selected = [];
    }

    /**
     * Downloads go through a route that streams the file; the browser stays on this page.
     */
    public function exportCsv(): void
    {
        if ($this->schema === null) {
            return;
        }

        $filter = $this->filter();

        $this->redirect(URL::temporarySignedRoute('projects.data.csv', now()->addMinutes(5), [
            'project' => $this->project->slug,
            'environment' => $this->environment,
            'table' => $this->schema->name,
            'where' => json_encode($filter->where),
            'orderBy' => $filter->orderBy,
            'order' => $filter->direction,
            'columns' => implode(',', $this->visibleColumns),
        ]));
    }

    public function downloadDatabase(): void
    {
        try {
            $this->authorize('downloadAppData', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Só o dono do projeto baixa o banco inteiro.', variant: 'danger');

            return;
        }

        $this->redirect(route('projects.data.download', ['project' => $this->project->slug, 'environment' => $this->environment]));
    }

    public function resetPreview(ResetPreviewDatabase $reset): void
    {
        try {
            $this->authorize('resetPreviewData', $this->project);
        } catch (AuthorizationException) {
            Flux::toast('Só o dono do projeto reseta os dados do preview.', variant: 'danger');

            return;
        }

        $reset->handle($this->project);
        $this->resetView();
        unset($this->tables);
        Flux::toast('Dados do preview resetados.');
    }

    public function render(RecordAdminRead $recordAdminRead): View
    {
        // Each render shows the table's rows: a read of the data.
        if ($this->schema !== null) {
            $recordAdminRead->handle($this->project, Auth::user(), $this->environmentEnum(), AppDataAuditAction::View, $this->table);
        }

        return view('livewire.projects.database');
    }

    public function placeholder(): View
    {
        return view('livewire.projects.database-placeholder');
    }

    private function filter(): AppRowFilterData
    {
        $where = [];

        foreach ($this->filters as $filter) {
            $where[$filter['column']][$filter['operator']] = FilterOperator::from($filter['operator'])->fromPanelText($filter['value']);
        }

        $orderBy = in_array($this->orderBy, $this->schema?->columnNames() ?? [], true) ? $this->orderBy : 'id';

        return new AppRowFilterData(where: $where, orderBy: $orderBy, direction: $this->order, page: $this->page, perPage: $this->perPage);
    }

    private function editAllowed(): bool
    {
        if (Auth::user()->can('editAppData', [$this->project, $this->environmentEnum()])) {
            return true;
        }

        Flux::toast('Você não pode editar os dados deste ambiente.', variant: 'danger');

        return false;
    }

    /**
     * The app exceptions carry English text for the SDK and the agent; the panel speaks pt-BR.
     */
    private function problem(AppException $exception): string
    {
        return match (true) {
            $exception instanceof AppRowRejected => 'O banco recusou o valor: '.$exception->getMessage(),
            $exception instanceof AppRowNotFound => 'Essa linha não existe mais.',
            $exception instanceof AppDatabaseFull => 'O banco desse ambiente atingiu o limite de tamanho.',
            $exception instanceof AppDatabaseBusy => 'O banco está ocupado. Tente de novo em instantes.',
            $exception instanceof AppQueryOutOfDate, $exception instanceof AppTableNotDeclared => 'A estrutura da tabela mudou. Recarregue o painel.',
            default => 'Não foi possível salvar a alteração.',
        };
    }

    private function afterWrite(): void
    {
        $this->resetValidation();
        unset($this->rows, $this->audits, $this->usage);
    }

    private function resetView(): void
    {
        $this->filters = [];
        $this->hiddenColumns = [];
        $this->selected = [];
        $this->newRow = [];
        $this->orderBy = 'id';
        $this->order = 'asc';
        $this->page = 1;
        $this->resetValidation();
        unset($this->tables, $this->rows, $this->snapshots, $this->audits, $this->usage, $this->isProduction, $this->canEditData, $this->canRestore);
    }

    private function environmentEnum(): AppEnvironment
    {
        return AppEnvironment::from($this->environment);
    }
}
