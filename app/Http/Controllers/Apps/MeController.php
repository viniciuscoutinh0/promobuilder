<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Data\Apps\AppContextData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MeController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);

        if ($context->user === null) {
            // A JSON null, which response()->json(null) would turn into {}.
            return new JsonResponse('null', json: true);
        }

        return response()->json([
            'id' => $context->user->id,
            'name' => $context->user->name,
            ...$context->user->appProfile(),
            'roles' => $context->roles(),
        ]);
    }
}
