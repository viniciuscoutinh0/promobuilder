<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Analytics\RecordPageView;
use App\Data\Apps\AppContextData;
use App\Services\Auth\HostCookie;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The tracker the builder puts in every published build calls this on each route change
 * (docs/design.md, "Análises"). The person comes from the app session, never from the script.
 */
final class AnalyticsController
{
    public function view(Request $request, RecordPageView $record): Response
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);
        $path = $request->validate(['path' => ['required', 'string', 'max:2048']])['path'];

        $response = response()->noContent();
        $visitor = (string) $request->cookie(HostCookie::visitorName());

        if ($context->user === null && $visitor === '') {
            $visitor = Str::random(40);
            $response->withCookie(HostCookie::visitor($visitor, $request->isSecure()));
        }

        $record->handle($context->project, $context->user ?? hash('sha256', $visitor), $path, now()->toImmutable());

        return $response;
    }
}
