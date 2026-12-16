<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Enums\GrantableKind;
use App\Models\SourceFolder;

final readonly class CreateSourceFolder
{
    /** Creating a folder that already exists returns it. */
    public function handle(GrantableKind $kind, string $name): SourceFolder
    {
        return SourceFolder::query()->firstOrCreate(['kind' => $kind, 'name' => trim($name)]);
    }
}
