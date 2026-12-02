<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Models\User;
use App\Queries\Skills\VisibleCatalogSkillsQuery;

/**
 * The catalog skills tagged on a request: each one the person may use, at most three (ADR 0008).
 */
final readonly class ResolveMessageSkills
{
    public const int LIMIT = 3;

    public function __construct(private VisibleCatalogSkillsQuery $visible) {}

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function handle(User $user, array $ids): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $ids)));

        if ($ids === []) {
            return [];
        }

        if (count($ids) > self::LIMIT) {
            throw TooManyMessageSkills::limit(self::LIMIT);
        }

        $visible = $this->visible->handle($user)->modelKeys();

        foreach ($ids as $id) {
            if (! in_array($id, $visible, true)) {
                throw SkillNotAvailable::id($id, $user);
            }
        }

        return $ids;
    }
}
