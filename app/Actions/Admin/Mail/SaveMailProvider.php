<?php

declare(strict_types=1);

namespace App\Actions\Admin\Mail;

use App\Data\Mail\MailProviderData;
use App\Enums\MailDriver;
use App\Exceptions\Mail\MailProviderFailed;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\User;

/**
 * A changed connection asks for a new test; the provider in use is tested before the change counts (ADR 0012).
 */
final readonly class SaveMailProvider
{
    public function __construct(private TestMailProvider $test) {}

    /**
     * @throws MailProviderFailed
     */
    public function handle(?MailProvider $provider, MailProviderData $data, User $by): MailProvider
    {
        $provider ??= new MailProvider;
        $driver = $data->driver;

        $provider->fill([
            'name' => $data->name,
            'driver' => $driver,
            'from_address' => $data->fromAddress,
            // Fields of another driver would only confuse the next edit: kept where they mean something.
            'host' => $driver->usesHost() ? $data->host : null,
            'port' => $driver->usesHost() ? $data->port : null,
            'username' => $driver->usesHost() ? $data->username : null,
            'access_key_id' => $driver->usesAccessKey() ? $data->accessKeyId : null,
            'region' => $driver === MailDriver::Ses ? $data->region : null,
            'updated_by' => $by->id,
        ]);

        if ($data->secret !== null) {
            $provider->secret = $data->secret;
        }

        if ($provider->isDirty(MailProvider::CONNECTION)) {
            $provider->tested_at = null;

            if ($provider->exists && MailSettings::current()->mail_provider_id === $provider->id) {
                // The apps keep sending through it: the change only counts once it works.
                $this->test->handle($provider, $by);
            }
        }

        $provider->save();

        return $provider;
    }
}
