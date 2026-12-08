<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Nakanos\RecordNakanoTransaction;
use App\Actions\Projects\AcceptProjectInvitations;
use App\Data\Auth\EntraUserData;
use App\Enums\NakanoTransactionKind;
use App\Models\NakanoSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Finds or creates the platform user for an Entra ID login. A new person may create projects
 * and gets the initial nakanos; later logins keep what the admin set. The profile follows Entra
 * on every login. Pending invitations to
 * the person's email become memberships.
 */
final readonly class SyncEntraUser
{
    public function __construct(
        private RecordNakanoTransaction $recordNakanos,
        private AcceptProjectInvitations $acceptInvitations,
    ) {}

    public function handle(EntraUserData $data): User
    {
        $user = User::query()->where('entra_object_id', $data->objectId)->first()
            ?? User::query()
                ->whereNull('entra_object_id')
                ->withEmail($data->email)
                ->first()
            ?? new User;

        // One transaction: a person created without the initial nakanos would never get them.
        DB::transaction(function () use ($user, $data): void {
            $isNew = ! $user->exists;

            $user->fill([
                'entra_object_id' => $data->objectId,
                'name' => $data->name,
                'email' => $data->email,
                'department' => $data->department,
                'job_title' => $data->jobTitle,
                'office_location' => $data->officeLocation,
            ]);

            // Graph not answering keeps the manager the person already had.
            if ($data->manager?->isKnown === true) {
                $user->manager_email = $data->manager->email;
            }

            if ($isNew) {
                $user->can_create_projects = true;
            }

            $user->save();

            if ($isNew) {
                $this->recordNakanos->handle($user, NakanoSettings::current()->initial_nakanos, NakanoTransactionKind::Initial);
            }

            $this->acceptInvitations->handle($user);
        });

        return $user->refresh();
    }
}
