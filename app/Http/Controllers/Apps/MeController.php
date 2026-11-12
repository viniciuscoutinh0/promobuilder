<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Data\Apps\AppContextData;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);

        return response()->json([
            'id' => $context->user->id,
            'name' => $context->user->name,
            'email' => $context->user->email,
        ]);
    }
}
