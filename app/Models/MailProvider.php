<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MailDriver;
use Database\Factories\MailProviderFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An account the apps' emails go out through (ADR 0012).
 */
#[Hidden(['secret'])]
final class MailProvider extends Model
{
    /** @use HasFactory<MailProviderFactory> */
    use HasFactory;

    /**
     * Columns that decide where and how a mail goes: changing one asks for a new test.
     */
    public const array CONNECTION = ['driver', 'host', 'port', 'username', 'access_key_id', 'region', 'secret', 'from_address'];

    /**
     * The mailer config Laravel's MailManager::build() takes.
     *
     * @return array<string, mixed>
     */
    public function mailerConfig(): array
    {
        return match ($this->driver) {
            MailDriver::Smtp => [
                'transport' => 'smtp',
                'host' => $this->host,
                'port' => $this->port,
                'username' => $this->username,
                'password' => $this->secret,
                'timeout' => 15,
            ],
            MailDriver::Resend => ['transport' => 'resend', 'key' => $this->secret],
            MailDriver::Ses => [
                'transport' => 'ses',
                'key' => $this->access_key_id,
                'secret' => $this->secret,
                'region' => $this->region,
            ],
        };
    }

    public function isTested(): bool
    {
        return $this->tested_at !== null;
    }

    protected function casts(): array
    {
        return [
            'driver' => MailDriver::class,
            'port' => 'int',
            'secret' => 'encrypted',
            'tested_at' => 'datetime',
        ];
    }
}
