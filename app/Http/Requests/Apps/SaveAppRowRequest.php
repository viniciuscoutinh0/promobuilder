<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\Apps\AppContextData;
use App\Data\Apps\AppTableData;
use App\Services\AppData\AppSchemaRules;
use App\Services\AppData\AppTableStore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Platform columns sent by the app are silently ignored.
 */
final class SaveAppRowRequest extends FormRequest
{
    private const int MAX_BYTES = 65_536;

    private ?AppTableData $table = null;

    /** @var list<string> */
    private array $columns = [];

    public function authorize(AppTableStore $store): bool
    {
        /** @var AppContextData $context */
        $context = $this->attributes->get(AppContextData::class);
        $this->table = $store->appTable($context, (string) $this->route('table'));
        $this->columns = AppSchemaRules::editableColumns($this->table->schema->columnNames());

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['data' => ['required', 'array']];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('data')) {
                    return;
                }

                $data = $this->rowData();

                if ($data === [] && $this->input('data') !== [] && array_is_list((array) $this->input('data'))) {
                    $validator->errors()->add('data', 'data must be an object of column: value.');

                    return;
                }

                $unknown = array_diff(array_keys($data), $this->columns);

                if ($unknown !== []) {
                    $validator->errors()->add('data', 'Unknown columns: '.implode(', ', $unknown).'. Columns: '.implode(', ', $this->columns).'.');
                }

                if (strlen((string) json_encode($data)) > self::MAX_BYTES) {
                    $validator->errors()->add('data', 'A row may hold at most '.self::MAX_BYTES.' bytes.');
                }
            },
        ];
    }

    public function table(): AppTableData
    {
        /** @var AppTableData */
        return $this->table;
    }

    /**
     * @return array<string, mixed>
     */
    public function rowData(): array
    {
        $data = $this->input('data');

        if (! is_array($data) || array_is_list($data) && $data !== []) {
            return [];
        }

        $tracked = $this->table()->tracksChanges();

        return array_filter(
            $data,
            fn (string|int $column): bool => ! AppSchemaRules::isSystemColumn((string) $column) && ! ($tracked && $column === AppSchemaRules::UPDATED_BY),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
