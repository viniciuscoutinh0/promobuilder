<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Dataset;
use App\Models\NamedQuery;

/**
 * The kinds of house data a project can be granted. The value is the morph alias stored in
 * project_data_grants.grantable_type.
 */
enum GrantableKind: string
{
    case Dataset = 'dataset';
    case NamedQuery = 'named_query';

    /**
     * @return array<string, class-string<Dataset|NamedQuery>>
     */
    public static function morphMap(): array
    {
        return array_combine(
            array_map(fn (self $kind): string => $kind->value, self::cases()),
            array_map(fn (self $kind): string => $kind->modelClass(), self::cases()),
        );
    }

    /**
     * @return class-string<Dataset|NamedQuery>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Dataset => Dataset::class,
            self::NamedQuery => NamedQuery::class,
        };
    }

    /**
     * Singular, lowercase, as admins and owners read it.
     */
    public function label(): string
    {
        return match ($this) {
            self::Dataset => 'tabela',
            self::NamedQuery => 'relatório',
        };
    }

    /**
     * Plural heading of the "Dados" panel.
     */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::Dataset => 'Tabelas',
            self::NamedQuery => 'Relatórios',
        };
    }

    /**
     * How the SDK calls it: api.dataset(...) and api.query(...).
     */
    public function sdkName(): string
    {
        return match ($this) {
            self::Dataset => 'dataset',
            self::NamedQuery => 'query',
        };
    }
}
