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

/**
 * db.table(name).list(...): filters, ordering and columns are checked against the table's schema.
 */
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
        $this->table = $context->table((string) $this->route('table'));
        $this->columns = $store->schemaOf($this->table)->columnNames();

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->listingRules($this->columns, WhereFilter::forAppTable($this->columns), (int) config('promobuilder.app_databases.max_page_size')),
            'select' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $unknown = array_diff($this->selected(), $this->columns);

                if ($unknown !== []) {
                    $validator->errors()->add('select', 'Unknown columns in select: '.implode(', ', $unknown).'.');
                }
            },
        ];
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

    /**
     * @return list<string>
     */
    private function selected(): array
    {
        $select = $this->input('select');

        return is_string($select) && $select !== ''
            ? array_values(array_unique(array_map('trim', explode(',', $select))))
            : [];
    }
}
