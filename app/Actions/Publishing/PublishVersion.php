<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Actions\AppData\MigrateProductionDatabase;
use App\Enums\BuildStatus;
use App\Exceptions\Publishing\VersionNotPublishable;
use App\Models\Deployment;
use App\Models\User;
use App\Models\Version;
use Illuminate\Support\Facades\DB;

/**
 * Points the published app at the build of one version, after applying its migrations to the
 * production database. Later edits do not reach production.
 */
final readonly class PublishVersion
{
    public function __construct(private MigrateProductionDatabase $migrateDatabase) {}

    /**
     * @param  list<string>  $confirmedDrops  Statements removing tables or columns that the publisher confirmed.
     */
    public function handle(Version $version, User $publisher, array $confirmedDrops = []): Deployment
    {
        if ($version->build_status !== BuildStatus::Succeeded) {
            throw VersionNotPublishable::buildNotSucceeded($version);
        }

        // Schema first: if it fails, production keeps serving the current version on the old schema.
        // Migrations are additive by rule, so the old code also runs on the new schema if the switch
        // below fails after they committed.
        $this->migrateDatabase->handle($version, $confirmedDrops);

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
