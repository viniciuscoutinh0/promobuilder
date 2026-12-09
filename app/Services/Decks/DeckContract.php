<?php

declare(strict_types=1);

namespace App\Services\Decks;

/**
 * What the platform, the builder, the exporter and the deck template agree on about a presentation,
 * read from the template's own copy (resources/deck-template/src/deck/contract.json), which the
 * template imports and the builder and the exporter ship.
 */
final class DeckContract
{
    /** @var array<string, mixed>|null */
    private static ?array $contract = null;

    /**
     * The file holding the deck's slides, inside the project.
     */
    public static function source(): string
    {
        return self::contract()['source'];
    }

    /**
     * Regex of a field's path in the deck object ("slides.3.title"), anchored, without delimiters.
     */
    public static function fieldPattern(): string
    {
        return self::contract()['field']['pattern'];
    }

    /**
     * Query parameter that opens a published deck's export view.
     */
    public static function exportQuery(): string
    {
        return self::contract()['export']['query'];
    }

    /**
     * Header carrying the export token to nginx's internal export port.
     */
    public static function exportTokenHeader(): string
    {
        return self::contract()['export']['tokenHeader'];
    }

    /**
     * MIME type of each export format, by format.
     *
     * @return array<string, string>
     */
    public static function exportFormats(): array
    {
        return self::contract()['export']['formats'];
    }

    /**
     * The exporter's error codes the platform words for the person, by name.
     *
     * @return array{timeout: string, deckUnavailable: string, unsupportedDeck: string}
     */
    public static function exportErrors(): array
    {
        return self::contract()['export']['errors'];
    }

    /**
     * @return array<string, mixed>
     */
    private static function contract(): array
    {
        /** @var array<string, mixed> $contract */
        $contract = self::$contract ??= json_decode((string) file_get_contents(resource_path('deck-template/src/deck/contract.json')), true, flags: JSON_THROW_ON_ERROR);

        return $contract;
    }
}
