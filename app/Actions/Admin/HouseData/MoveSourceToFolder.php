<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Enums\GrantableKind;
use App\Models\Dataset;
use App\Models\NamedQuery;
use Illuminate\Support\Facades\DB;

final readonly class MoveSourceToFolder
{
    public function __construct(private CreateSourceFolder $createFolder) {}

    /** A null `$folder` is the root. */
    public function handle(Dataset|NamedQuery $source, ?string $folder): void
    {
        DB::transaction(function () use ($source, $folder): void {
            if ($folder !== null) {
                $folder = $this->createFolder->handle(GrantableKind::from($source->getMorphClass()), $folder)->name;
            }

            $source->update(['folder' => $folder]);
        });
    }
}
