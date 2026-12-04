<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where the catalog skills of a chat request come from (ADR 0008).
 */
enum SkillSource
{
    /**
     * Picked by the person now: checked against the skills they may use.
     */
    case Tagged;

    /**
     * Carried from an earlier request (a retry, a build fix): checked when they were tagged, so only
     * the ones still turned on are kept.
     */
    case Carried;

    /**
     * A request the platform sends on top of a typed one (answers, a runtime fix, building the spec):
     * it follows the skills of the last typed request.
     */
    case InheritLatest;
}
