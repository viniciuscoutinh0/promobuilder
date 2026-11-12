<?php

declare(strict_types=1);

namespace App\Exceptions\Workspace;

final class WorkspaceCommandFailed extends WorkspaceException
{
    /**
     * @param  list<string>  $command
     */
    public static function for(array $command, string $output): self
    {
        return new self('Workspace command ['.implode(' ', $command).'] failed: '.trim($output));
    }
}
