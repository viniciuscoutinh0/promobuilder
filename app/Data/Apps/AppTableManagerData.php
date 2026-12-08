<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Models\User;

/**
 * One entry of a table's managedBy: who manages rows, by role, by a condition on the row, or both
 * (ADR 0013). The condition maps columns of the row to the person's profile (user.<field>) or to
 * the scope of their assignment (scope.<key>).
 */
final readonly class AppTableManagerData
{
    /** user.<field> => the column of the users table that holds it. */
    public const array PROFILE_FIELDS = [
        'email' => 'email',
        'department' => 'department',
        'jobTitle' => 'job_title',
        'office' => 'office_location',
        'managerEmail' => 'manager_email',
    ];

    /**
     * @param  array<string, string>  $match  column of the row => "user.<field>" or "scope.<key>"
     */
    public function __construct(
        public ?string $role = null,
        public array $match = [],
    ) {}

    /**
     * Whether it manages every row: a role with no condition.
     */
    public function isUnconditional(): bool
    {
        return $this->match === [];
    }

    /**
     * The values the row must hold for this person, or null when the person or the scope lacks one.
     *
     * @param  array<string, string>|null  $scope
     * @return array<string, string>|null
     */
    public function conditionFor(User $user, ?array $scope): ?array
    {
        $condition = [];

        foreach ($this->match as $column => $source) {
            [$from, $key] = explode('.', $source, 2);
            $value = $from === 'user' ? $user->getAttribute(self::PROFILE_FIELDS[$key]) : ($scope[$key] ?? null);

            if (! is_string($value) || $value === '') {
                return null;
            }

            $condition[$column] = $value;
        }

        return $condition;
    }

    /**
     * @return string|array{role?: string, match?: array<string, string>}
     */
    public function toArray(): string|array
    {
        if ($this->match === [] && $this->role !== null) {
            return $this->role;
        }

        return array_filter(['role' => $this->role, 'match' => $this->match], fn (mixed $value): bool => $value !== null);
    }
}
