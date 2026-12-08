<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Apps\Emails\DeliverAppEmail;
use App\Actions\Apps\Emails\FailAppEmail;
use App\Data\Emails\RenderedEmailData;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends an app's email through the provider in use; the rendered email travels in the payload, never
 * in the database (ADR 0012).
 */
final class SendAppEmailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public string $sendId, public RenderedEmailData $email) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(DeliverAppEmail $deliver): void
    {
        $deliver->handle($this->sendId, $this->email);
    }

    public function failed(Throwable $exception): void
    {
        app(FailAppEmail::class)->handle($this->sendId, $exception);
    }
}
