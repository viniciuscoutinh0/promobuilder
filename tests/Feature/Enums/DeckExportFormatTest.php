<?php

declare(strict_types=1);

use App\Enums\DeckExportFormat;
use App\Services\Decks\DeckContract;

it('offers exactly the formats the deck contract lists', function (): void {
    expect(array_column(DeckExportFormat::cases(), 'value'))->toEqualCanonicalizing(array_keys(DeckContract::exportFormats()));
});
