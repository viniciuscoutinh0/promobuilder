<?php

declare(strict_types=1);

use App\Enums\DeckExportFormat;
use App\Services\Exports\DeckExports;
use Illuminate\Support\Facades\Storage;

it('deletes the exports past the time they are kept, and files no export claims', function (): void {
    Storage::fake('local');
    $exports = app(DeckExports::class);
    $old = $exports->done($exports->start(1, 1, 1, DeckExportFormat::Pptx), 'ANTIGO');
    $this->travel(DeckExports::KEEP_SECONDS + 1)->seconds();
    $new = $exports->done($exports->start(1, 1, 1, DeckExportFormat::Pdf), 'NOVO');
    Storage::disk('local')->put('deck-exports/01JORPHAN0000000000000000.pdf', 'x');

    $this->artisan('promobuilder:prune-deck-exports')->assertSuccessful();

    expect($exports->download($new, 'novo.pdf'))->not->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
    $this->travelBack();
    expect($exports->download($old, 'antigo.pptx'))->toBeNull();
});

it('leaves the file of an export still finishing', function (): void {
    Storage::fake('local');
    $exports = app(DeckExports::class);
    $running = $exports->running($exports->start(1, 1, 1, DeckExportFormat::Pdf));
    // done() writes the file before it records the export as done.
    Storage::disk('local')->put("deck-exports/{$running->id}.pdf", 'QUASE');

    $this->artisan('promobuilder:prune-deck-exports')->assertSuccessful();

    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
});
