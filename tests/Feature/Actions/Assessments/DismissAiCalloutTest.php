<?php

declare(strict_types=1);

use App\Actions\Assessments\DismissAiCallout;
use App\Models\User;

it('remembers that the person closed the callout', function (): void {
    $user = User::factory()->create();

    app(DismissAiCallout::class)->handle($user);

    expect($user->refresh()->ai_callout_dismissed_at)->not->toBeNull();
});
