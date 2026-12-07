<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\Ai\AiProviderData;
use App\Enums\AiDriver;
use App\Models\AiProvider;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class AiProviderForm extends Form
{
    #[Locked]
    public ?int $providerId = null;

    public string $name = '';

    public string $driver = 'openai';

    /** Never filled from the database: blank on edit keeps the stored one. */
    public string $api_key = '';

    public string $url = '';

    public string $api_version = '';

    public bool $store = false;

    public function fillFrom(AiProvider $provider): void
    {
        $this->providerId = $provider->id;
        $this->name = $provider->name;
        $this->driver = $provider->driver->value;
        $this->api_key = '';
        $this->url = (string) $provider->url;
        $this->api_version = (string) $provider->api_version;
        $this->store = $provider->store;
    }

    public function selectedDriver(): AiDriver
    {
        return AiDriver::tryFrom($this->driver) ?? AiDriver::OpenAi;
    }

    public function toData(): AiProviderData
    {
        $data = $this->validate();

        return new AiProviderData(
            name: $data['name'],
            driver: AiDriver::from($data['driver']),
            apiKey: $data['api_key'] === '' ? null : $data['api_key'],
            url: $data['url'] === '' ? null : rtrim($data['url'], '/'),
            apiVersion: $data['api_version'] === '' ? null : $data['api_version'],
            store: (bool) $data['store'],
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $driver = $this->selectedDriver();

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('ai_providers', 'name')->ignore($this->providerId)],
            'driver' => ['required', Rule::enum(AiDriver::class)],
            'api_key' => [$driver->requiresKey() && $this->providerId === null ? 'required' : 'nullable', 'string', 'max:500'],
            'url' => [$driver->requiresUrl() ? 'required' : 'nullable', 'url:http,https', 'max:255'],
            'api_version' => [$driver->hasApiVersion() ? 'required' : 'nullable', 'string', 'max:30'],
            'store' => ['boolean'],
        ];
    }
}
