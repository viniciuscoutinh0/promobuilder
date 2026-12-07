<?php

declare(strict_types=1);

use App\Models\User;

it('takes the first letters of the first and last name', function (string $name, string $initials): void {
    expect(User::factory()->make(['name' => $name])->initials)->toBe($initials);
})->with([
    'two names' => ['Aleksandra Wiśniewska-Kowalczyk', 'AW'],
    'middle names skipped' => ['João Pedro de Oliveira Santos', 'JS'],
    'suffix skipped' => ['João Pedro de Oliveira Santos Montgomery Jr.', 'JM'],
    'roman suffix skipped' => ['Charles Montgomery III', 'CM'],
    'one name' => ['Jo', 'J'],
    'lowercase' => ['maria silva', 'MS'],
    'diacritics' => ['Ñandú Ötzi', 'ÑÖ'],
    'combining mark' => ["E\u{0301}lise Tha\u{0309}o", "E\u{0301}T"],
    'emoji first' => ['🌸 Mai Sakura', 'MS'],
    'extra spaces' => ['  Ana   Lima  ', 'AL'],
]);

it('is empty when the name has no letters', function (): void {
    expect(User::factory()->make(['name' => '🌸 ✨'])->initials)->toBe('');
});
