<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\Apps\AppContextData;
use App\Enums\ColumnType;
use App\Exceptions\Apps\AppDataNotGranted;
use App\Models\NamedQuery;
use App\Queries\HouseData\GrantedSourceQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * api.query(name, params): parameters are validated and typed from the query's declaration.
 */
final class RunNamedQueryRequest extends FormRequest
{
    private ?NamedQuery $namedQuery = null;

    public function authorize(GrantedSourceQuery $granted): bool
    {
        /** @var AppContextData $context */
        $context = $this->attributes->get(AppContextData::class);
        $name = (string) $this->route('query');

        $this->namedQuery = $granted->handle($context->project, NamedQuery::class, $name)
            ?? throw AppDataNotGranted::for('query', $name);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['params' => ['nullable', 'array']];

        foreach ($this->declared() as $parameter) {
            $rules['params.'.$parameter['name']] = [
                $parameter['required'] ? 'required' : 'nullable',
                ...match (ColumnType::from($parameter['type'])) {
                    ColumnType::Integer => ['integer'],
                    ColumnType::Decimal => ['numeric'],
                    ColumnType::Boolean => ['boolean'],
                    ColumnType::Date => ['date_format:Y-m-d'],
                    ColumnType::DateTime => ['date'],
                    ColumnType::String => ['string', 'max:4000'],
                },
            ];
        }

        return $rules;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $given = array_keys((array) $this->input('params', []));
                $unknown = array_diff($given, array_column($this->declared(), 'name'));

                if ($unknown !== []) {
                    $validator->errors()->add('params', 'Unknown parameters: '.implode(', ', $unknown).'.');
                }
            },
        ];
    }

    public function namedQuery(): NamedQuery
    {
        /** @var NamedQuery */
        return $this->namedQuery;
    }

    /**
     * Every declared parameter, typed; missing optional ones are null.
     *
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        /** @var array<string, mixed> $given */
        $given = $this->validated('params') ?? [];
        $values = [];

        foreach ($this->declared() as $parameter) {
            $value = $given[$parameter['name']] ?? null;

            $values[$parameter['name']] = $value === null ? null : match (ColumnType::from($parameter['type'])) {
                ColumnType::Integer => (int) $value,
                ColumnType::Decimal => (float) $value,
                ColumnType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                default => (string) $value,
            };
        }

        return $values;
    }

    /**
     * @return list<array{name: string, type: string, required: bool}>
     */
    private function declared(): array
    {
        return $this->namedQuery?->parameters ?? [];
    }
}
