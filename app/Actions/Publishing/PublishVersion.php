<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Enums\BuildStatus;
use App\Exceptions\Publishing\VersionNotPublishable;
use App\Models\Deployment;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\DB;

/**
 * Points the published app at the build of one version. Later edits do not reach production.
 */
final readonly class PublishVersion
{
    public function handle(Version $version, User $publisher): Deployment
    {
        if ($version->build_status !== BuildStatus::Succeeded) {
            throw VersionNotPublishable::buildNotSucceeded($version);
        }

        return DB::transaction(function () use ($version, $publisher): Deployment {
            $version->project()->update(['published_version_id' => $version->id]);

            return Deployment::query()->create([
                'project_id' => $version->project_id,
                'version_id' => $version->id,
                'published_by' => $publisher->id,
            ]);
        });
    }
}
