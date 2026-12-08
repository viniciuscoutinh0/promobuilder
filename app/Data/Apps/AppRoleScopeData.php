<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Services\AppData\AppSchemaRules;
use Illuminate\Validation\ValidationException;

/**
 * Values an assignment limits its role to, as {"setor": "Compras"} (ADR 0013). Stored as canonical
 * JSON so the same scope is the same row.
 */
final readonly class AppRoleScopeData
{
    public const int MAX_KEYS = 5;

    public const int MAX_VALUE = 100;

    /** The column that stores it, in the unique index of the assignments. */
    private const int MAX_STORED = 255;

    /**
     * @param  array<string, string>  $values
     */
    private function __construct(public array $values) {}

    /**
     * @throws ValidationException When it is not a small map of texts.
     */
    public static function fromInput(mixed $scope): ?self
    {
        if ($scope === null || $scope === []) {
            return null;
        }

        if (! is_array($scope) || array_is_list($scope) || count($scope) > self::MAX_KEYS) {
            throw ValidationException::withMessages(['scope' => 'The scope is an object of up to '.self::MAX_KEYS.' keys, as {"setor": "Compras"}.']);
        }

        foreach ($scope as $key => $value) {
            if (! AppSchemaRules::isValidName((string) $key) || ! is_string($value) || trim($value) === '' || mb_strlen($value) > self::MAX_VALUE) {
                throw ValidationException::withMessages(['scope' => 'Each scope key is a lowercase name and each value a text of up to '.self::MAX_VALUE.' characters.']);
            }
        }

        /** @var array<string, string> $scope */
        ksort($scope);
        $parsed = new self(array_map(trim(...), $scope));

        if (mb_strlen((string) self::encode($parsed)) > self::MAX_STORED) {
            throw ValidationException::withMessages(['scope' => 'The scope is too long: keep keys and values short ('.self::MAX_STORED.' characters in all).']);
        }

        return $parsed;
    }

    public static function fromStored(?string $json): ?self
    {
        /** @var array<string, string>|null $values */
        $values = $json === null ? null : json_decode($json, true);

        return is_array($values) ? new self($values) : null;
    }

    public static function encode(?self $scope): ?string
    {
        return $scope === null ? null : json_encode($scope->values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
