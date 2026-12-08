<?php

declare(strict_types=1);

namespace App\Data\Apps;

/**
 * Who a role of an app goes to: an email of the company or a group of the admin, never both.
 */
final readonly class AppRoleHolderData
{
    private function __construct(
        public ?string $email,
        public ?int $groupId,
    ) {}

    public static function email(string $email): self
    {
        return new self(mb_strtolower(trim($email)), null);
    }

    public static function group(int $groupId): self
    {
        return new self(null, $groupId);
    }
}
