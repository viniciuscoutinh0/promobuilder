<?php

declare(strict_types=1);

use App\Services\Exports\DeckExports;
use Illuminate\Support\Facades\Storage;

it('deletes deck exports older than the five minutes they are kept', function (): void {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $disk->put(DeckExports::DIRECTORY.'/antigo.pptx', 'x');
    touch($disk->path(DeckExports::DIRECTORY.'/antigo.pptx'), now()->subSeconds(DeckExports::KEEP_SECONDS + 1)->getTimestamp());
    $disk->put(DeckExports::DIRECTORY.'/novo.pdf', 'x');

    $this->artisan('promobuilder:prune-deck-exports')->assertSuccessful();

    expect($disk->exists(DeckExports::DIRECTORY.'/antigo.pptx'))->toBeFalse()
        ->and($disk->exists(DeckExports::DIRECTORY.'/novo.pdf'))->toBeTrue();
});
