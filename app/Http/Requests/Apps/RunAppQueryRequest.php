<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\Apps\AppContextData;
use App\Exceptions\Apps\AppQueryNotFound;
use App\Services\AppData\AppQueryCompiler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * db.query(name, params): a query from db/queries of the served version. Every declared parameter
 * must be sent (null allowed); :current_user always comes from the session.
 */
final class RunAppQueryRequest extends FormRequest
{
    /** @var array{sql: string, params: list<string>}|null */
    private ?array $appQuery = null;

    public function authorize(): bool
    {
        /** @var AppContextData $context */
        $context = $this->attributes->get(AppContextData::class);
        $name = (string) $this->route('query');

        $this->appQuery = $context->manifest->query($name) ?? throw AppQueryNotFound::named($name);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = ['params' => ['nullable', 'array']];

        foreach ($this->appQuery['params'] ?? [] as $name) {
            $rules["params.{$name}"] = ['present'];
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
                foreach ((array) $this->input('params', []) as $name => $value) {
                    if ($name === AppQueryCompiler::CURRENT_USER) {
                        continue;
                    }

                    if (! in_array($name, $this->appQuery['params'] ?? [], true)) {
                        $validator->errors()->add('params', "Unknown parameter \"{$name}\".");
                    } elseif (! is_scalar($value) && $value !== null) {
                        $validator->errors()->add('params', "Parameter \"{$name}\" must be a string, number, boolean or null.");
                    }
                }
            },
        ];
    }

    /**
     * @return array{sql: string, params: list<string>}
     */
    public function appQuery(): array
    {
        /** @var array{sql: string, params: list<string>} */
        return $this->appQuery;
    }

    /**
     * @return array<string, mixed>
     */
    public function parameters(): array
    {
        $given = (array) $this->input('params', []);

        return array_intersect_key($given, array_flip($this->appQuery()['params']));
    }
}
