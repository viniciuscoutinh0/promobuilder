<?php

declare(strict_types=1);

use App\Events\ProjectChannel;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(ProjectChannel::PATTERN, fn (User $user, Project $project): bool => $user->can('view', $project));
