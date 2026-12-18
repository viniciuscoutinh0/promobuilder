<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

/**
 * What an anonymous visitor of a public app (ADR 0024) cannot do until they click "Entrar".
 */
final class AppSignInRequired extends AppException
{
    public static function toUse(string $feature): self
    {
        return new self("Sign in to use {$feature}: anonymous visitors of a public app cannot. Offer pb.auth.signIn().");
    }

    public function status(): int
    {
        return 403;
    }

    public function errorCode(): string
    {
        return 'sign_in_required';
    }
}
