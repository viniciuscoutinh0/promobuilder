<?php

declare(strict_types=1);

namespace App\Services\Apps;

use App\Enums\CollectionAccess;
use App\Exceptions\Apps\InvalidAppManifest;
use JsonException;
use stdClass;

/**
 * The app.config.json of a project: which data collections the app uses and who sees their records.
 * Written by the agent, validated at build time, enforced by the gateway.
 *
 *     {"collections": {"tasks": {"access": "per-user"}, "products": {"access": "shared"}}}
 */
final readonly class AppManifest
{
    public const string FILE = 'app.config.json';

    public const int MAX_COLLECTIONS = 50;

    public const string NAME_PATTERN = '/^[a-z][a-z0-9_]{0,63}\z/';

    /**
     * @param  array<string, CollectionAccess>  $collections
     */
    private function __construct(private array $collections) {}

    public static function fromJson(?string $json): self
    {
        if ($json === null) {
            return new self([]);
        }

        try {
            // Objects stay objects here, so "{}" and "[]" can be told apart.
            $decoded = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidAppManifest::because('app.config.json is not valid JSON: '.$exception->getMessage().'.');
        }

        if (! $decoded instanceof stdClass) {
            throw InvalidAppManifest::because('app.config.json must be a JSON object.');
        }

        $collections = $decoded->collections ?? new stdClass;

        if (! $collections instanceof stdClass) {
            throw InvalidAppManifest::because('"collections" must be an object keyed by collection name.');
        }

        /** @var array<string, mixed> $asArray */
        $asArray = json_decode((string) json_encode($collections), true);

        return self::parse(['collections' => $asArray]);
    }

    /**
     * Rebuilds a manifest stored by toArray(); null means the version has none.
     *
     * @param  array<string, mixed>|null  $stored
     */
    public static function fromArray(?array $stored): self
    {
        return $stored === null ? new self([]) : self::parse($stored);
    }

    public function access(string $collection): ?CollectionAccess
    {
        return $this->collections[$collection] ?? null;
    }

    /**
     * @return array{collections: array<string, array{access: string}>}
     */
    public function toArray(): array
    {
        return [
            'collections' => array_map(fn (CollectionAccess $access): array => ['access' => $access->value], $this->collections),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $decoded
     */
    private static function parse(array $decoded): self
    {
        $collections = $decoded['collections'] ?? [];

        if (! is_array($collections) || array_is_list($collections) && $collections !== []) {
            throw InvalidAppManifest::because('"collections" must be an object keyed by collection name.');
        }

        if (count($collections) > self::MAX_COLLECTIONS) {
            throw InvalidAppManifest::because('An app may declare at most '.self::MAX_COLLECTIONS.' collections.');
        }

        $parsed = [];

        foreach ($collections as $name => $definition) {
            $name = (string) $name;

            if (preg_match(self::NAME_PATTERN, $name) !== 1) {
                throw InvalidAppManifest::because("Invalid collection name \"{$name}\": use lowercase letters, digits and underscores, starting with a letter.");
            }

            $access = is_array($definition) && is_string($definition['access'] ?? null)
                ? CollectionAccess::tryFrom($definition['access'])
                : null;

            if ($access === null) {
                throw InvalidAppManifest::because("Collection \"{$name}\" needs \"access\": \"shared\" or \"per-user\".");
            }

            $parsed[$name] = $access;
        }

        return new self($parsed);
    }
}
