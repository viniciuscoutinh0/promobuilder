<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\EntraUserData;
use App\Models\User;

/**
 * Finds or creates the platform user for an Entra ID login. Permissions are never granted here:
 * they live in the PromoBuilder admin.
 */
final readonly class SyncEntraUser
{
    public function handle(EntraUserData $data): User
    {
        $user = User::query()->where('entra_object_id', $data->objectId)->first()
            ?? User::query()
                ->whereNull('entra_object_id')
                ->whereRaw('lower(email) = ?', [$data->email])
                ->first()
            ?? new User;

        $user->fill([
            'entra_object_id' => $data->objectId,
            'name' => $data->name,
            'email' => $data->email,
        ])->save();

        return $user->refresh();
    }
}
