<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

/**
 * A deck's code names company data the project may not use: its build fails, so the agent fixes it
 * before anyone opens the deck. Apps leave this to the gateway (ProjectKind::checksDataSourcesOnBuild).
 */
final class DataSourceNotApproved extends HouseDataException
{
    /**
     * @param  list<string>  $queries
     * @param  list<string>  $datasets
     */
    public static function for(array $queries, array $datasets): self
    {
        $names = [
            ...array_map(fn (string $name): string => "query \"{$name}\"", $queries),
            ...array_map(fn (string $name): string => "dataset \"{$name}\"", $datasets),
        ];

        return new self('the code uses company data not approved for this project: '.implode(', ', $names)
            .'. Use only the sources listed under "Company data" in your instructions; for anything else, use example values and tell the person to request access.');
    }
}
