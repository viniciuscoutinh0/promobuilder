<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\Ai\AiModelData;
use App\Models\AiModel;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class AiModelForm extends Form
{
    #[Locked]
    public ?int $modelId = null;

    public ?int $ai_provider_id = null;

    public string $name = '';

    public string $input_price = '';

    public string $cache_read_price = '';

    public string $cache_write_price = '';

    public string $output_price = '';

    public function fillFrom(AiModel $model): void
    {
        $this->modelId = $model->id;
        $this->ai_provider_id = $model->ai_provider_id;
        $this->name = $model->name;
        $this->input_price = self::price($model->input_price);
        $this->cache_read_price = self::price($model->cache_read_price);
        $this->cache_write_price = self::price($model->cache_write_price);
        $this->output_price = self::price($model->output_price);
    }

    public function toData(): AiModelData
    {
        // pt-BR keyboards type 1,25.
        foreach (['input_price', 'cache_read_price', 'cache_write_price', 'output_price'] as $key) {
            $this->{$key} = str_replace(',', '.', trim($this->{$key}));
        }

        $data = $this->validate();
        $price = fn (string $key): ?string => $data[$key] === '' || $data[$key] === null ? null : (string) $data[$key];

        return new AiModelData(
            aiProviderId: (int) $data['ai_provider_id'],
            name: trim($data['name']),
            inputPrice: $price('input_price'),
            cacheReadPrice: $price('cache_read_price'),
            cacheWritePrice: $price('cache_write_price'),
            outputPrice: $price('output_price'),
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $price = ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,4'];

        return [
            'ai_provider_id' => ['required', 'integer', Rule::exists('ai_providers', 'id')],
            'name' => ['required', 'string', 'max:150', Rule::unique('ai_models', 'name')->where('ai_provider_id', $this->ai_provider_id)->ignore($this->modelId)],
            'input_price' => $price,
            'cache_read_price' => $price,
            'cache_write_price' => $price,
            'output_price' => $price,
        ];
    }

    /**
     * The stored decimal without trailing zeros: 1.2500 reads 1.25.
     */
    private static function price(?string $value): string
    {
        return $value === null ? '' : rtrim(rtrim($value, '0'), '.');
    }
}
