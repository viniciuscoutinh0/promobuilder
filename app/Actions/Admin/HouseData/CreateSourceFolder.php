<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Enums\GrantableKind;
use App\Models\SourceFolder;
use Illuminate\Support\Str;

final readonly class CreateSourceFolder
{
    /**
     * A folder whose name differs only in case or surrounding spaces is the same folder: it is returned,
     * with its own spelling, so "vendas" never splits "Vendas" in two.
     */
    public function handle(GrantableKind $kind, string $name): SourceFolder
    {
        $name = trim($name);

        return SourceFolder::query()->where('kind', $kind)->whereRaw('lower(name) = ?', [Str::lower($name)])->first()
            ?? SourceFolder::query()->createOrFirst(['kind' => $kind, 'name' => $name]);
    }
}
