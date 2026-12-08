<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\Mail\MailProviderData;
use App\Enums\MailDriver;
use App\Models\MailProvider;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class MailProviderForm extends Form
{
    #[Locked]
    public ?int $providerId = null;

    public string $name = '';

    public string $driver = 'smtp';

    public string $from_address = '';

    public string $host = '';

    public string $port = '587';

    public string $username = '';

    public string $access_key_id = '';

    public string $region = '';

    /** Never filled from the database: blank on edit keeps the stored one. */
    public string $secret = '';

    public function fillFrom(MailProvider $provider): void
    {
        $this->providerId = $provider->id;
        $this->name = $provider->name;
        $this->driver = $provider->driver->value;
        $this->from_address = $provider->from_address;
        $this->host = (string) $provider->host;
        $this->port = (string) ($provider->port ?? '587');
        $this->username = (string) $provider->username;
        $this->access_key_id = (string) $provider->access_key_id;
        $this->region = (string) $provider->region;
        $this->secret = '';
    }

    public function selectedDriver(): MailDriver
    {
        return MailDriver::tryFrom($this->driver) ?? MailDriver::Smtp;
    }

    public function toData(): MailProviderData
    {
        $data = $this->validate();
        $blank = fn (string $value): ?string => $value === '' ? null : $value;

        return new MailProviderData(
            name: $data['name'],
            driver: MailDriver::from($data['driver']),
            fromAddress: mb_strtolower($data['from_address']),
            host: $blank($data['host']),
            port: $data['port'] === '' ? null : (int) $data['port'],
            username: $blank($data['username']),
            accessKeyId: $blank($data['access_key_id']),
            region: $blank($data['region']),
            secret: $blank($data['secret']),
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $driver = $this->selectedDriver();
        $required = fn (bool $needed): string => $needed ? 'required' : 'nullable';

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('mail_providers', 'name')->ignore($this->providerId)],
            'driver' => ['required', Rule::enum(MailDriver::class)],
            'from_address' => ['required', 'email:strict', 'max:255'],
            'host' => [$required($driver->usesHost()), 'string', 'max:255'],
            'port' => [$required($driver->usesHost()), 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'access_key_id' => [$required($driver->usesAccessKey()), 'string', 'max:255'],
            'region' => [$required($driver->usesAccessKey()), 'string', 'max:30'],
            'secret' => [$required($driver->requiresSecret() && $this->providerId === null), 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'from_address' => 'remetente',
            'host' => 'servidor',
            'port' => 'porta',
            'access_key_id' => 'access key id',
            'region' => 'região',
            'secret' => mb_lcfirst($this->selectedDriver()->secretLabel()),
        ];
    }
}
