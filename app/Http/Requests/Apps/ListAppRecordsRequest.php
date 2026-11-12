<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Actions\Apps\CreateAppRecord;
use App\Data\Apps\AppRecordFilterData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ListAppRecordsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'where' => ['nullable', 'string', 'json', 'max:4000'],
            'orderBy' => ['nullable', 'in:createdAt,updatedAt'],
            'order' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:'.config('promobuilder.apps.max_page_size')],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('where') || $this->filled('where') === false) {
                    return;
                }

                $where = json_decode((string) $this->input('where'), true);

                if (! is_array($where) || ($where !== [] && array_is_list($where))) {
                    $validator->errors()->add('where', 'where must be a JSON object of field: value pairs.');

                    return;
                }

                foreach ($where as $field => $value) {
                    if (in_array($field, CreateAppRecord::RESERVED_FIELDS, true)) {
                        $validator->errors()->add('where', "where cannot filter by \"{$field}\": use get(id) or the per-user access rule.");

                        return;
                    }

                    if (is_array($value)) {
                        $validator->errors()->add('where', 'where values must be strings, numbers, booleans or null.');

                        return;
                    }
                }
            },
        ];
    }

    public function filter(): AppRecordFilterData
    {
        /** @var array<string, string|int|float|bool|null> $where */
        $where = $this->filled('where') ? json_decode((string) $this->validated('where'), true) : [];

        return new AppRecordFilterData(
            where: $where,
            orderBy: $this->validated('orderBy') ?? 'createdAt',
            direction: $this->validated('order') ?? 'desc',
            page: (int) ($this->validated('page') ?? 1),
            perPage: (int) ($this->validated('perPage') ?? 50),
        );
    }
}
