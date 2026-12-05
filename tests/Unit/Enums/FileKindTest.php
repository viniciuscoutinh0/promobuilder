<?php

declare(strict_types=1);

use App\Enums\FileKind;

it('names the accepted formats as people call them', function (): void {
    expect(FileKind::acceptedFormats())->toBe('Excel, Word, PowerPoint, PDF ou imagens');
});
