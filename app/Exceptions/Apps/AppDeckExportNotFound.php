<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppDeckExportNotFound extends AppException
{
    public static function notADeck(): self
    {
        return new self('Only presentations export to .pptx and PDF.');
    }

    public static function export(string $id): self
    {
        return new self("There is no export {$id} of this deck for this user.");
    }

    public static function file(): self
    {
        return new self('The file of this export is no longer kept. Ask for it again.');
    }

    public function status(): int
    {
        return 404;
    }

    public function errorCode(): string
    {
        return 'not_found';
    }
}
