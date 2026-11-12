<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class SaveAppRecordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'data' => [
                'present',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_array($value) && $value !== [] && array_is_list($value)) {
                        $fail('The record must be a JSON object, not a list.');

                        return;
                    }

                    $limit = (int) config('promobuilder.apps.max_record_bytes');

                    if (strlen((string) json_encode($value)) > $limit) {
                        $fail("The record exceeds {$limit} bytes.");
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function record(): array
    {
        /** @var array<string, mixed> */
        return $this->validated('data');
    }
}
