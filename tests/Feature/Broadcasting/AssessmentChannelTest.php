<?php

declare(strict_types=1);

use App\Events\AssessmentUpdated;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

it('lets only the person hear their assessment', function (): void {
    $user = User::factory()->create();
    $authorize = Broadcast::getChannels()->get(AssessmentUpdated::PATTERN);

    expect($authorize($user, (string) $user->id))->toBeTrue()
        ->and($authorize($user, (string) ($user->id + 1)))->toBeFalse();
});
