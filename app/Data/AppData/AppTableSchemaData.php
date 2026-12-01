<?php

declare(strict_types=1);

namespace App\Data\AppData;

/**
 * A table of an app's SQLite database, as read from the database itself.
 */
final readonly class AppTableSchemaData
{
    /**
     * @param  list<array{name: string, type: string, notNull: bool, primaryKey: bool, default: ?string}>  $columns
     * @param  list<array{name: string, unique: bool, columns: list<string>}>  $indexes
     */
    public function __construct(
        public string $name,
        public bool $strict,
        public array $columns,
        public array $indexes,
    ) {}

    /**
     * @return list<string>
     */
    public function columnNames(): array
    {
        return array_column($this->columns, 'name');
    }

    public function hasColumn(string $name): bool
    {
        return in_array($name, $this->columnNames(), true);
    }
}
