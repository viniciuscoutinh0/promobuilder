<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppForbidden extends AppException
{
    public static function notFromApp(): self
    {
        return new self('Requests must come from the app itself through the PromoBuilder SDK.');
    }

    public static function noAccess(): self
    {
        return new self('This user no longer has access to the app.');
    }

    public static function notAppAdmin(): self
    {
        return new self('Only the admins of the app assign and take back its roles.');
    }

    /**
     * @param  list<string>  $columns
     */
    public static function managerColumns(string $table, array $columns): self
    {
        return new self('Only the roles that manage "'.$table.'" write '.implode(', ', $columns).'. Leave them out for everyone else.');
    }

    public static function exportReadsOnly(): self
    {
        return new self('An export only reads the data of the deck.');
    }

    public static function notPublished(): self
    {
        return new self('This app is not published.');
    }

    public function status(): int
    {
        return 403;
    }

    public function errorCode(): string
    {
        return 'forbidden';
    }
}
