<?php

declare(strict_types=1);

use App\Services\Routines\RowsCsv;

it('writes a header and the rows, opening in Excel with accents and without running formulas', function (): void {
    $csv = app(RowsCsv::class)->from([
        ['nome' => 'Água', 'obs' => '=HYPERLINK("x")', 'tags' => ['a']],
        ['nome' => 'Dorflex', 'obs' => '-5', 'tags' => null],
    ]);

    expect($csv)->toBe("\u{FEFF}nome,obs,tags\nÁgua,\"'=HYPERLINK(\"\"x\"\")\",\"[\"\"a\"\"]\"\nDorflex,'-5,\n");
});
