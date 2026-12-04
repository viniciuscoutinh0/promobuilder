<?php

declare(strict_types=1);

namespace App\Actions\Versions;

use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Events\VersionUpdated;
use App\Jobs\BuildVersionJob;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\DB;

final readonly class RecordVersion
{
    public function handle(
        Project $project,
        string $commitSha,
        VersionSource $source,
        ?string $summary = null,
        ?User $createdBy = null,
        ?int $messageId = null,
        int $autofixAttempt = 0,
    ): Version {
        $version = DB::transaction(function () use ($project, $commitSha, $source, $summary, $createdBy, $messageId, $autofixAttempt): Version {
            $number = (int) $project->versions()->lockForUpdate()->max('number') + 1;

            $version = $project->versions()->create([
                'number' => $number,
                'commit_sha' => $commitSha,
                'source' => $source,
                'summary' => $summary,
                'message_id' => $messageId,
                'created_by' => $createdBy?->id,
                'build_status' => BuildStatus::Pending,
                'autofix_attempt' => $autofixAttempt,
            ]);

            $project->update(['current_version_id' => $version->id]);

            return $version;
        });

        DB::afterCommit(fn () => VersionUpdated::send($version));
        BuildVersionJob::dispatch($version->id)->afterCommit();

        return $version;
    }
}
