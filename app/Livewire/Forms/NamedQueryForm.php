<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\HouseData\NamedQueryData;
use App\Enums\ColumnType;
use App\Enums\GrantableKind;
use App\Enums\SourceAccess;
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

    public string $folder = '';

    public bool $is_active = true;

    /** "Requer permissão": a restricted source is also global (ADR 0020). */
    public bool $is_restricted = true;

    public bool $is_global = true;

    public function fillFrom(NamedQuery $query): void
    {
        $this->queryId = $query->id;
        $this->db_connection_id = $query->db_connection_id;
        $this->name = $query->name;
        $this->label = $query->label;
        $this->description = (string) $query->description;
        $this->sql = $query->sql;
        $this->parameters = $query->parameters;
        $this->folder = (string) $query->folder;
        $this->is_active = $query->is_active;
        $this->is_restricted = $query->is_restricted;
        $this->is_global = $query->is_global;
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
            access: SourceAccess::fromFlags((bool) $data['is_restricted'], (bool) $data['is_global']),
            folder: trim((string) $data['folder']) === '' ? null : trim((string) $data['folder']),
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
            'folder' => ['nullable', 'string', 'max:80'],
            'is_active' => ['boolean'],
            'is_restricted' => ['boolean'],
            'is_global' => ['boolean'],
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
