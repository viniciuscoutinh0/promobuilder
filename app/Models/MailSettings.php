<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MailSettingsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The single row of the apps' email settings, created by its migration (ADR 0012).
 */
final class MailSettings extends Model
{
    /** @use HasFactory<MailSettingsFactory> */
    use HasFactory;

    /** To, cc and bcc together, in one email of an app. */
    public const int MAX_RECIPIENTS = 10;

    protected $table = 'mail_settings';

    public static function current(): self
    {
        return self::query()->firstOrFail();
    }

    /**
     * @return BelongsTo<MailProvider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(MailProvider::class, 'mail_provider_id');
    }

    public function hasProvider(): bool
    {
        return $this->mail_provider_id !== null;
    }

    public function uses(MailProvider $provider): bool
    {
        return $this->mail_provider_id === $provider->id;
    }

    /**
     * Domains the apps may send to: the company's and the extra ones, lowercase, each once.
     *
     * @return list<string>
     */
    public function allowedDomains(): array
    {
        return array_values(array_unique([...config('promobuilder.invite_domains'), ...$this->extra_domains]));
    }

    /**
     * Whether an app may send to this address: its domain is one of the allowed, exactly.
     */
    public function allows(string $email): bool
    {
        $domain = mb_strtolower((string) mb_strrchr($email, '@'));

        return $domain !== '' && in_array(mb_substr($domain, 1), $this->allowedDomains(), true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'extra_domains' => 'array',
            'daily_limit' => 'int',
            'per_minute_limit' => 'int',
        ];
    }
}
