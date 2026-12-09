<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\Apps\AppForbidden;
use App\Services\Auth\ExportTokens;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On every route of a published app's gateway: an export token only reads the deck's data (ADR
 * 0016). The routes the exporter reads drop this middleware (withoutMiddleware in routes/gateway.php).
 */
final readonly class RefuseExportToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (ExportTokens::fromRequest($request) !== null) {
            throw AppForbidden::exportReadsOnly();
        }

        return $next($request);
    }
}
