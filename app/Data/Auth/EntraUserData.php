<?php

declare(strict_types=1);

namespace App\Data\Auth;

use Laravel\Socialite\Contracts\User as SocialiteUser;

final readonly class EntraUserData
{
    public function __construct(
        public string $objectId,
        public string $name,
        public string $email,
    ) {}

    public static function fromSocialite(SocialiteUser $user): self
    {
        /** @var array{userPrincipalName?: string, mail?: string} $raw */
        $raw = method_exists($user, 'getRaw') ? $user->getRaw() : [];
        $email = $user->getEmail() ?? $raw['mail'] ?? $raw['userPrincipalName'] ?? '';

        return new self(
            objectId: (string) $user->getId(),
            name: (string) ($user->getName() ?? $email),
            email: mb_strtolower($email),
        );
    }
}
