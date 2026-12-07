<?php

declare(strict_types=1);

use App\Actions\Nakanos\SaveNakanoSettings;
use App\Models\NakanoSettings;
use App\Models\User;

it('saves the initial balance and who changed it', function (): void {
    $admin = User::factory()->admin()->create();

    app(SaveNakanoSettings::class)->handle(750, $admin);

    expect(NakanoSettings::current())
        ->initial_nakanos->toBe(750)
        ->updated_by->toBe($admin->id);
});
