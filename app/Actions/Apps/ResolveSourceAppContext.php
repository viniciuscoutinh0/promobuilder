<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppContextData;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppSourceAppRefused;
use App\Models\Project;
use App\Models\User;

/**
 * The app a deck came from, as the deck's reader reaches it (ADR 0025): its published version and
 * database, with that person's access and roles, as if the person opened the app.
 */
final readonly class ResolveSourceAppContext
{
    public function __construct(private ResolveAppSession $resolveSession) {}

    /**
     * @return AppContextData|null null when the deck was made from no app
     *
     * @throws AppSourceAppRefused when the app is not published or the reader may not open it
     */
    public function handle(Project $deck, User $reader): ?AppContextData
    {
        $app = $deck->sourceApp()->first();

        if ($app === null) {
            return null;
        }

        // Checked on every call, like the session: reading stops as soon as the app's access does.
        if (! $reader->can(HostKind::App->ability(), $app)) {
            throw AppSourceAppRefused::noAccess();
        }

        $version = HostKind::App->servedVersion($app)->first(['versions.id', 'versions.app_config']) ?? throw AppSourceAppRefused::notPublished();

        return $this->resolveSession->forUser(HostKind::App, $app, $reader, $version);
    }
}
