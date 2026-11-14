<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\AppData\ResetPreviewDatabase;
use App\Data\AppData\AppRowFilterData;
use App\Data\AppData\AppTableSchemaData;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Queries\AppData\BrowseAppTableQuery;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Banco" tab: the app's tables, schema and rows per environment, read-only, with CSV export,
 * download of the .sqlite file and reset of the preview data.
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

        return app(BrowseAppTableQuery::class)->handle($this->project, $this->environmentEnum(), $this->schema->name, $this->filter());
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

    public function addFilter(): void
    {
        $this->validate([
            'newColumn' => ['required', Rule::in($this->schema?->columnNames() ?? [])],
            'newOperator' => ['required', Rule::in(AppRowFilterData::OPERATORS)],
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

        $this->reset('newColumn', 'newValue');
        $this->newOperator = 'eq';
        $this->page = 1;
    }

    public function removeFilter(int $index): void
    {
        unset($this->filters[$index]);
        $this->filters = array_values($this->filters);
        $this->page = 1;
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, $this->schema?->columnNames() ?? [], true)) {
            return;
        }

        $this->order = $this->orderBy === $column && $this->order === 'asc' ? 'desc' : 'asc';
        $this->orderBy = $column;
        $this->page = 1;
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
    }

    public function nextPage(): void
    {
        if ($this->page * $this->perPage < $this->rows['total']) {
            $this->page++;
        }
    }

    public function previousPage(): void
    {
        $this->page = max(1, $this->page - 1);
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

    public function render(): View
    {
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
            $where[$filter['column']][$filter['operator']] = match ($filter['operator']) {
                'in' => array_map('trim', explode(',', $filter['value'])),
                'isNull' => ! in_array(strtolower(trim($filter['value'])), ['0', 'false', 'não', 'nao'], true),
                default => $filter['value'],
            };
        }

        $orderBy = in_array($this->orderBy, $this->schema?->columnNames() ?? [], true) ? $this->orderBy : 'id';

        return new AppRowFilterData(where: $where, orderBy: $orderBy, direction: $this->order, page: $this->page, perPage: $this->perPage);
    }

    private function resetView(): void
    {
        $this->filters = [];
        $this->hiddenColumns = [];
        $this->orderBy = 'id';
        $this->order = 'asc';
        $this->page = 1;
        $this->resetValidation();
        unset($this->tables, $this->rows);
    }

    private function environmentEnum(): AppEnvironment
    {
        return AppEnvironment::from($this->environment);
    }
}
