<?php

declare(strict_types=1);

namespace App\Enums;

enum AppAccess: string
{
    /** Any user who signs in to the platform. */
    case Company = 'company';

    /** Owner, editors, and the users and groups chosen by the owner. */
    case Restricted = 'restricted';

    /** Anyone on the company network, anonymous until they sign in (ADR 0024). Production only. */
    case Public = 'public';

    public function label(): string
    {
        return match ($this) {
            self::Company => 'Toda a empresa',
            self::Restricted => 'Pessoas e grupos escolhidos',
            self::Public => 'Qualquer pessoa, sem login',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Company => 'Quem entra com a conta da empresa.',
            self::Restricted => 'Só quem você escolher, além do dono e dos editores.',
            self::Public => 'Abre na rede da empresa sem entrar. Quem não entra fica anônimo.',
        };
    }

    /** Heroicon of the access card in Publicar. */
    public function icon(): string
    {
        return match ($this) {
            self::Company => 'building-office-2',
            self::Restricted => 'user-group',
            self::Public => 'globe-alt',
        };
    }

    /**
     * Every person of the company opens the app, signed in or not.
     */
    public function opensToEveryone(): bool
    {
        return $this !== self::Restricted;
    }
}
