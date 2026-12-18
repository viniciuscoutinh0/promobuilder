<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\Apps\AppContextData;
use App\Exceptions\Apps\AppSignInRequired;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gateway routes that need to know who calls (ADR 0024): roles, emails and deck downloads. Runs
 * after AuthenticateAppRequest; the parameter names the feature in the error.
 */
final readonly class RequireAppUser
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);

        if (! $context->signedIn()) {
            throw AppSignInRequired::toUse($feature);
        }

        return $next($request);
    }
}
