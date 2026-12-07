<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Nakanos\RecordNakanoTransaction;
use App\Data\Auth\EntraUserData;
use App\Enums\NakanoTransactionKind;
use App\Models\NakanoSettings;
use App\Models\ProjectInvitation;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Finds or creates the platform user for an Entra ID login. Permissions are never granted here:
 * they live in the PromoBuilder admin. A new person gets the initial nakanos, and
 * every person the projects their email was invited to.
 */
final readonly class SyncEntraUser
{
    public function __construct(private RecordNakanoTransaction $recordNakanos) {}

    public function handle(EntraUserData $data): User
    {
        $user = User::query()->where('entra_object_id', $data->objectId)->first()
            ?? User::query()
                ->whereNull('entra_object_id')
                ->whereRaw('lower(email) = ?', [$data->email])
                ->first()
            ?? new User;

        // One transaction: a person created without the initial nakanos would never get them.
        DB::transaction(function () use ($user, $data): void {
            $user->fill([
                'entra_object_id' => $data->objectId,
                'name' => $data->name,
                'email' => $data->email,
            ])->save();

            if ($user->wasRecentlyCreated) {
                $this->recordNakanos->handle($user, NakanoSettings::current()->initial_nakanos, NakanoTransactionKind::Initial);
            }

            $this->acceptInvitations($user);
        });

        return $user->refresh();
    }

    /**
     * The projects shared with the person's email before they ever signed in become theirs (ADR 0011).
     */
    private function acceptInvitations(User $user): void
    {
        ProjectInvitation::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])
            ->get()
            ->each(function (ProjectInvitation $invitation) use ($user): void {
                ProjectMember::query()->firstOrCreate(
                    ['project_id' => $invitation->project_id, 'user_id' => $user->id],
                    ['role' => $invitation->role],
                );
                $invitation->delete();
            });
    }
}
