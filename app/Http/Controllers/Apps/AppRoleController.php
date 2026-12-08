<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Apps\Roles\AssignAppRole;
use App\Actions\Apps\Roles\RevokeAppRole;
use App\Data\Apps\AppContextData;
use App\Http\Requests\Apps\AppRoleRequest;
use App\Models\Group;
use App\Queries\Apps\AppRolesQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * pb.roles: the app's roles and who holds them, in the environment the host serves (ADR 0013).
 */
final class AppRoleController
{
    public function index(Request $request, AppRolesQuery $roles): JsonResponse
    {
        $context = $this->context($request);

        return response()->json(['data' => $roles->holders($context->project, $context->environment, $context->manifest)]);
    }

    public function groups(): JsonResponse
    {
        return response()->json(['data' => Group::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function assign(AppRoleRequest $request, AssignAppRole $assign): JsonResponse
    {
        $context = $this->context($request);
        $assignment = $assign->handle($context->project, $context->environment, $context->manifest, $context->user, $request->role(), $request->holder(), $request->scope());

        return response()->json(
            ['role' => $assignment->role, 'email' => $assignment->email, 'groupId' => $assignment->group_id, 'scope' => $assignment->scopeValues()],
            $assignment->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function revoke(AppRoleRequest $request, RevokeAppRole $revoke): Response
    {
        $context = $this->context($request);
        $revoke->handle($context->project, $context->environment, $context->manifest, $context->user, $request->role(), $request->holder(), $request->scope());

        return response()->noContent();
    }

    private function context(Request $request): AppContextData
    {
        /** @var AppContextData */
        return $request->attributes->get(AppContextData::class);
    }
}
