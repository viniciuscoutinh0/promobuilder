<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\HouseData\NamedQueryData;
use App\Enums\ColumnType;
use App\Enums\GrantableKind;
use App\Models\NamedQuery;
use App\Services\HouseData\ReadOnlySql;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class NamedQueryForm extends Form
{
    #[Locked]
    public ?int $queryId = null;

    public ?int $db_connection_id = null;

    public string $name = '';

    public string $label = '';

    public string $description = '';

    public string $sql = '';

    /** @var list<array{name: string, type: string, required: bool}> */
    public array $parameters = [];

    public bool $is_active = true;

    public function fillFrom(NamedQuery $query): void
    {
        $this->queryId = $query->id;
        $this->db_connection_id = $query->db_connection_id;
        $this->name = $query->name;
        $this->label = $query->label;
        $this->description = (string) $query->description;
        $this->sql = $query->sql;
        $this->parameters = $query->parameters;
        $this->is_active = $query->is_active;
    }

    public function toData(): NamedQueryData
    {
        $data = $this->validate();

        return new NamedQueryData(
            connectionId: (int) $data['db_connection_id'],
            name: $data['name'],
            label: $data['label'],
            description: $data['description'] === '' ? null : $data['description'],
            sql: $data['sql'],
            parameters: array_values(array_map(fn (array $parameter): array => [
                'name' => (string) $parameter['name'],
                'type' => (string) $parameter['type'],
                'required' => (bool) ($parameter['required'] ?? false),
            ], $data['parameters'] ?? [])),
            isActive: (bool) $data['is_active'],
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'db_connection_id' => ['required', 'integer', 'exists:db_connections,id'],
            // The SDK name: api.query("vendas_por_loja", {...}).
            'name' => ['required', 'string', 'regex:/^'.GrantableKind::NAME.'\z/', Rule::unique('named_queries', 'name')->ignore($this->queryId)],
            'label' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sql' => ['required', 'string', 'max:20000'],
            'parameters' => ['array', 'max:30'],
            'parameters.*.name' => ['required', 'string', 'regex:/^'.ReadOnlySql::PARAMETER.'\z/', 'distinct'],
            'parameters.*.type' => ['required', Rule::enum(ColumnType::class)],
            'parameters.*.required' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['name.regex' => 'Use letras minúsculas, números e _ (ex.: vendas_por_loja).'];
    }
}
