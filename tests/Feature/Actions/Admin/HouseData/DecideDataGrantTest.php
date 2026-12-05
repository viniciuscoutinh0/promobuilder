<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\DecideDataGrant;
use App\Enums\GrantStatus;
use App\Models\ProjectDataGrant;
use App\Models\User;

it('records the decision and who made it', function (bool $approve, GrantStatus $status): void {
    $this->freezeSecond();
    $admin = User::factory()->admin()->create();
    $grant = ProjectDataGrant::factory()->create();

    app(DecideDataGrant::class)->handle($grant, $admin, $approve);

    expect($grant->refresh())
        ->status->toBe($status)
        ->decided_by->toBe($admin->id)
        ->decided_at->toEqual(now());
})->with([
    'approve' => [true, GrantStatus::Approved],
    'reject' => [false, GrantStatus::Rejected],
]);
