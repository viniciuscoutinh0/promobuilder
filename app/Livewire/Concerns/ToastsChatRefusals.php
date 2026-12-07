<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Exceptions\Chat\ChatException;
use Closure;
use Flux\Flux;

/**
 * Components that send chat requests: a refusal (busy project, no nakanos left, a decided draft...)
 * becomes a toast with its notice.
 */
trait ToastsChatRefusals
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $action
     * @return TResult|null Null when the action was refused.
     */
    private function orToastRefusal(Closure $action): mixed
    {
        try {
            return $action();
        } catch (ChatException $exception) {
            $this->toastRefusal($exception);

            return null;
        }
    }

    private function toastRefusal(ChatException $exception): void
    {
        Flux::toast($exception->notice(), variant: $exception->isBlocking() ? 'danger' : 'warning');
    }
}
