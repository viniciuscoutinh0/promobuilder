<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Actions\Chat\EnsureDailyQuota;
use App\Actions\Chat\SendMessage;
use App\Data\Projects\StartedProjectData;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Models\User;

/**
 * The new project screen: one request creates the project, names it after the request and sends
 * the request to the agent (docs/design.md, "Layout inspirado no Lovable").
 */
final readonly class StartProjectFromPrompt
{
    public function __construct(
        private EnsureDailyQuota $ensureDailyQuota,
        private CreateProject $createProject,
        private NameProjectFromPrompt $nameProject,
        private SendMessage $sendMessage,
    ) {}

    /**
     * @throws DailyQuotaExceeded when the quota is spent: checked first, so no empty project is left behind
     */
    public function handle(User $owner, string $prompt, bool $planMode): StartedProjectData
    {
        $this->ensureDailyQuota->handle($owner);

        $project = $this->createProject->handle($owner, $this->nameProject->handle($prompt));

        try {
            $this->sendMessage->handle($project, $owner, $prompt, planMode: $planMode);
        } catch (DailyQuotaExceeded) {
            // Spent by another tab in the meantime: the project exists, the request did not run.
            return new StartedProjectData($project, queued: false);
        }

        return new StartedProjectData($project, queued: true);
    }
}
