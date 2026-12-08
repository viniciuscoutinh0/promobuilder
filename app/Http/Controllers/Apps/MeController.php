<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Data\Apps\AppContextData;
use App\Queries\Apps\AppRolesQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MeController
{
    public function __invoke(Request $request, AppRolesQuery $roles): JsonResponse
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);

        return response()->json([
            'id' => $context->user->id,
            'name' => $context->user->name,
            'email' => $context->user->email,
            'department' => $context->user->department,
            'jobTitle' => $context->user->job_title,
            'office' => $context->user->office_location,
            'managerEmail' => $context->user->manager_email,
            'roles' => $roles->held($context->project, $context->environment, $context->manifest, $context->user),
        ]);
    }
}
