<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Enums\GrantableKind;
use App\Models\SourceFolder;
use Illuminate\Support\Facades\DB;

final readonly class DeleteSourceFolder
{
    /** The folder's sources go back to the root; none is deleted. */
    public function handle(GrantableKind $kind, string $name): void
    {
        DB::transaction(function () use ($kind, $name): void {
            $kind->modelClass()::query()->where('folder', $name)->update(['folder' => null]);
            SourceFolder::query()->where('kind', $kind)->where('name', $name)->delete();
        });
    }
}
