<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Analytics\RecordPageView;
use App\Data\Apps\AppContextData;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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

        $record->handle($context->project, $context->user, $path, now()->toImmutable());

        return response()->noContent();
    }
}
