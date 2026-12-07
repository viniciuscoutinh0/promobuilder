<?php

declare(strict_types=1);

namespace App\Actions\Nakanos;

use App\Models\NakanoSettings;
use App\Models\User;

final readonly class SaveNakanoSettings
{
    public function handle(int $initialNakanos, User $admin): void
    {
        NakanoSettings::current()->update([
            'initial_nakanos' => $initialNakanos,
            'updated_by' => $admin->id,
        ]);
    }
}
