<?php

declare(strict_types=1);

namespace App\Enums;

use App\Data\Apps\AppRoleScopeData;
use App\Rules\CompanyEmail;
use App\Services\Builder\BuilderContract;

/**
 * Why a role of an app cannot be given (ADR 0013): told to the app's code in English, and to the
 * project owner in Mais → Papéis in Portuguese.
 */
enum AppRoleRefusal: string
{
    case UndeclaredRole = 'role';
    case OutsideEmail = 'email';
    case UnknownGroup = 'groupId';
    case InvalidScope = 'scope';

    /**
     * The request field it is about.
     */
    public function field(): string
    {
        return $this->value;
    }

    public function message(): string
    {
        return match ($this) {
            self::UndeclaredRole => 'The app does not declare this role: add it under "roles" in '.BuilderContract::appConfigFile().' and build again.',
            self::OutsideEmail => 'Roles go only to emails of '.implode(', ', CompanyEmail::domains()).'.',
            self::UnknownGroup => 'There is no such group.',
            self::InvalidScope => 'The scope is an object of up to '.AppRoleScopeData::MAX_KEYS.' lowercase keys with short text values, as {"setor": "Compras"}.',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::UndeclaredRole => 'A versão deste ambiente não declara esse papel.',
            self::OutsideEmail => 'Só e-mails de '.implode(', ', CompanyEmail::domains()).'.',
            self::UnknownGroup => 'Esse grupo não existe mais.',
            self::InvalidScope => 'Use um campo em minúsculas e um valor curto, como setor = Compras.',
        };
    }
}
