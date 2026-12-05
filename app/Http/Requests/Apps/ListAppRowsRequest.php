<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\AppData\AppRowFilterData;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppTableData;
use App\Http\Requests\Apps\Concerns\ValidatesListing;
use App\Rules\WhereFilter;
use App\Services\AppData\AppTableStore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ListAppRowsRequest extends FormRequest
{
    use ValidatesListing;

    private ?AppTableData $table = null;

    /** @var list<string> */
    private array $columns = [];

    public function authorize(AppTableStore $store): bool
    {
        /** @var AppContextData $context */
        $context = $this->attributes->get(AppContextData::class);
        $this->table = $store->appTable($context, (string) $this->route('table'));
        $this->columns = $this->table->schema->columnNames();

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->listingRules($this->columns, WhereFilter::forAppTable($this->columns), (int) config('promobuilder.app_databases.max_page_size')),
            ...$this->selectRules(),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->rejectUnknownSelected($validator, $this->columns)];
    }

    public function table(): AppTableData
    {
        /** @var AppTableData */
        return $this->table;
    }

    public function filter(): AppRowFilterData
    {
        return new AppRowFilterData(...$this->listing(), select: $this->selected());
    }
}
