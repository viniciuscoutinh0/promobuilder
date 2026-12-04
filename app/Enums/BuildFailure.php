<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a build failed, as the builder reports it (.docker/builder/contract.json "buildFailures").
 */
enum BuildFailure: string
{
    /** The project's code or its config files (app.config.json, db/*.sql) did not build. */
    case Code = 'code';
    case TypeCheck = 'typecheck';
    case Tests = 'tests';
    case Lint = 'lint';
    /** The project asks for packages the platform does not install. */
    case Packages = 'packages';
    case Timeout = 'timeout';
    case CheckerUnavailable = 'checker_unavailable';
    /** The builder or the platform itself failed (export, disk, preview database...). */
    case Internal = 'internal';

    /**
     * A change to the code can make the build pass, so the agent may try one on its own.
     */
    public function agentCanFix(): bool
    {
        return in_array($this, [self::Code, self::TypeCheck, self::Tests, self::Lint], true);
    }
}
