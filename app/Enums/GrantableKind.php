<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Dataset;
use App\Models\NamedQuery;

/**
 * The value is the morph alias stored in grantable_type of data_grants and project_data_sources.
 */
enum GrantableKind: string
{
    case Dataset = 'dataset';
    case NamedQuery = 'named_query';

    /**
     * A source's name, as apps call it (api.dataset("produtos"), api.query("vendas_por_loja")): the
     * admin forms' rule and the gateway's route constraint. Up to 64 characters, like its column.
     */
    public const string NAME = '[a-z][a-z0-9_]{0,63}';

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

    public function label(): string
    {
        return match ($this) {
            self::Dataset => 'tabela',
            self::NamedQuery => 'relatório',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::Dataset => 'Tabelas',
            self::NamedQuery => 'Relatórios',
        };
    }

    public function sdkName(): string
    {
        return match ($this) {
            self::Dataset => 'dataset',
            self::NamedQuery => 'query',
        };
    }
}
