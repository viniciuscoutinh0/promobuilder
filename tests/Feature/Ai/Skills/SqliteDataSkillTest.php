<?php

declare(strict_types=1);

use App\Services\AppData\AppSchemaRules;
use App\Services\Builder\BuilderContract;

// The sqlite-data skill is static markdown that tells the agent the app database's contract; the
// platform enforces that contract from its own constants, so the text must follow them.

function sqliteDataSkill(): string
{
    return (string) file_get_contents(resource_path('agent-skills/sqlite-data/SKILL.md'));
}

it('names the system columns the platform fills', function (): void {
    $columns = collect(AppSchemaRules::SYSTEM_COLUMNS)
        ->map(fn (string $type, string $column): string => $column === 'id' ? "id {$type} PRIMARY KEY" : "{$column} {$type}")
        ->implode(', ');

    expect(sqliteDataSkill())->toContain("`{$columns}`");
});

it('states the row cap of an app query', function (): void {
    expect(sqliteDataSkill())->toContain('(at most '.config('promobuilder.app_databases.max_query_rows').' rows)');
});

it('names the app config file the builder reads', function (): void {
    expect(sqliteDataSkill())->toContain('in '.BuilderContract::appConfigFile().' at the project root');
});
