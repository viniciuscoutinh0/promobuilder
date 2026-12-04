<?php

declare(strict_types=1);

namespace App\Http\Requests\Projects;

use App\Data\AppData\AppRowFilterData;
use App\Data\AppData\AppTableSchemaData;
use App\Enums\AppEnvironment;
use App\Http\Requests\Apps\Concerns\ValidatesListing;
use App\Models\Project;
use App\Queries\AppData\BrowseAppTableQuery;
use App\Rules\WhereFilter;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * The signed CSV link of the "Banco" panel: the table and filter it was made with (see
 * AppRowFilterData::toQuery()), checked like the gateway's listing.
 */
final class ExportAppTableRequest extends FormRequest
{
    use ValidatesListing;

    private ?AppEnvironment $environment = null;

    private ?AppTableSchemaData $schema = null;

    public function authorize(BrowseAppTableQuery $query): bool
    {
        /** @var Project $project */
        $project = $this->route('project');
        $this->environment = AppEnvironment::tryFrom((string) $this->route('environment')) ?? abort(404);
        Gate::authorize('viewAppData', [$project, $this->environment]);

        $this->schema = $query->tables($project, $this->environment)[(string) $this->route('table')] ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $columns = $this->schema?->columnNames() ?? [];

        return [
            ...$this->listingRules($columns, WhereFilter::forAppTable($columns), (int) config('promobuilder.app_databases.max_page_size')),
            ...$this->selectRules(),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->rejectUnknownSelected($validator, $this->schema?->columnNames() ?? [])];
    }

    public function environment(): AppEnvironment
    {
        /** @var AppEnvironment */
        return $this->environment;
    }

    public function schema(): AppTableSchemaData
    {
        /** @var AppTableSchemaData */
        return $this->schema;
    }

    /**
     * The columns of the file, in order: the selected ones, or all.
     */
    public function filter(): AppRowFilterData
    {
        return new AppRowFilterData(...$this->listing(), select: $this->selected() ?: $this->schema()->columnNames());
    }

    /**
     * The table may have changed since the link was made (a new build dropped it or a filtered
     * column): such a link is not found.
     */
    protected function failedValidation(ValidatorContract $validator): never
    {
        abort(404);
    }
}
