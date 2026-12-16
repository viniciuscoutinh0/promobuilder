<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\HouseData\DatasetData;
use App\Enums\GrantableKind;
use App\Enums\SourceAccess;
use App\Models\Dataset;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class DatasetForm extends Form
{
    #[Locked]
    public ?int $datasetId = null;

    public ?int $db_connection_id = null;

    public string $source = '';

    /** @var list<string> */
    public array $columns = [];

    public string $name = '';

    public string $label = '';

    public string $description = '';

    public string $folder = '';

    public bool $is_active = true;

    /** "Requer permissão": a restricted source is also global (ADR 0020). */
    public bool $is_restricted = true;

    public bool $is_global = true;

    public function fillFrom(Dataset $dataset): void
    {
        $this->datasetId = $dataset->id;
        $this->db_connection_id = $dataset->db_connection_id;
        $this->source = $dataset->source;
        $this->columns = array_column($dataset->columns, 'name');
        $this->name = $dataset->name;
        $this->label = $dataset->label;
        $this->description = (string) $dataset->description;
        $this->folder = (string) $dataset->folder;
        $this->is_active = $dataset->is_active;
        $this->is_restricted = $dataset->is_restricted;
        $this->is_global = $dataset->is_global;
    }

    public function toData(): DatasetData
    {
        $data = $this->validate();

        return new DatasetData(
            connectionId: (int) $data['db_connection_id'],
            name: $data['name'],
            label: $data['label'],
            description: $data['description'] === '' ? null : $data['description'],
            source: $data['source'],
            columns: array_values(array_map(strval(...), $data['columns'])),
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
            'source' => ['required', 'string', 'max:256'],
            'columns' => ['required', 'array', 'min:1', 'max:200'],
            'columns.*' => ['string', 'max:128'],
            // The SDK name: api.dataset("produtos").
            'name' => ['required', 'string', 'regex:/^'.GrantableKind::NAME.'\z/', Rule::unique('datasets', 'name')->ignore($this->datasetId)],
            'label' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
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
        return ['name.regex' => 'Use letras minúsculas, números e _ (ex.: produtos_ativos).'];
    }
}
