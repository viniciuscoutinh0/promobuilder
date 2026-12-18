<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Apps\ResolveSourceAppContext;
use App\Data\Apps\AppContextData;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The /source-app routes of a deck's gateway (ADR 0025): swaps the deck's context for the context of
 * the app it came from, so the app's own table and query routes answer. Runs after RequireAppUser.
 */
final readonly class UseSourceAppContext
{
    public function __construct(private ResolveSourceAppContext $resolve) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var AppContextData $deck */
        $deck = $request->attributes->get(AppContextData::class);
        /** @var User $reader RequireAppUser let only a signed in person through */
        $reader = $deck->user;

        $request->attributes->set(AppContextData::class, $this->resolve->handle($deck->project, $reader) ?? abort(404));

        return $next($request);
    }
}
