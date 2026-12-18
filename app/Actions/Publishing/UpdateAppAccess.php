<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Enums\AppAccess;
use App\Enums\HostKind;
use App\Models\Project;
use App\Services\Auth\HostSessionStore;
use Illuminate\Support\Facades\DB;

/**
 * Who may open the published app. Owner and editors always may; the lists apply to "restricted".
 * Opening it to anyone ends its sessions.
 */
final readonly class UpdateAppAccess
{
    public function __construct(private HostSessionStore $sessions) {}

    /**
     * @param  list<int>  $userIds
     * @param  list<int>  $groupIds
     */
    public function handle(Project $project, AppAccess $access, array $userIds, array $groupIds): void
    {
        $opens = $access === AppAccess::Public && $project->app_access !== AppAccess::Public;

        DB::transaction(function () use ($project, $access, $userIds, $groupIds): void {
            $project->update(['app_access' => $access]);
            $project->appUsers()->sync($userIds);
            $project->appGroups()->sync($groupIds);
        });

        // ADR 0024: in a public app nobody stays identified without clicking "Entrar" after the switch.
        if ($opens) {
            $this->sessions->endSessions(HostKind::App, $project->id);
        }
    }
}
