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
        public ?string $department = null,
        public ?string $jobTitle = null,
        public ?string $officeLocation = null,
        /** Null, like an unknown manager, keeps the one already stored. */
        public ?EntraManagerData $manager = null,
    ) {}

    public static function fromSocialite(SocialiteUser $user, EntraManagerData $manager): self
    {
        /** @var array{userPrincipalName?: string, mail?: string, department?: ?string, jobTitle?: ?string, officeLocation?: ?string} $raw */
        $raw = method_exists($user, 'getRaw') ? $user->getRaw() : [];
        $email = $user->getEmail() ?? $raw['mail'] ?? $raw['userPrincipalName'] ?? '';

        return new self(
            objectId: (string) $user->getId(),
            name: (string) ($user->getName() ?? $email),
            email: mb_strtolower($email),
            department: self::filled($raw['department'] ?? null),
            jobTitle: self::filled($raw['jobTitle'] ?? null),
            officeLocation: self::filled($raw['officeLocation'] ?? null),
            manager: $manager,
        );
    }

    private static function filled(?string $value): ?string
    {
        return blank($value) ? null : trim($value);
    }
}
