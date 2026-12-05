<?php

declare(strict_types=1);

namespace App\Exceptions\Workspace;

final class InvalidWorkspacePath extends WorkspaceException
{
    public static function for(string $path): self
    {
        return new self("Path [{$path}] is outside the project or points to a protected location.");
    }

    public static function missing(string $path): self
    {
        return new self("File [{$path}] does not exist in the project.");
    }

    public static function tooLarge(string $path, int $bytes, int $limit): self
    {
        return new self("File [{$path}] has {$bytes} bytes; the limit is {$limit}.");
    }

    public static function tooManyFiles(string $folder, int $limit): self
    {
        return new self("Folder [{$folder}] would have more than {$limit} .sql files.");
    }

    public static function foldersTooLarge(int $bytes, int $limit): self
    {
        return new self("The database folders would have {$bytes} bytes; the limit is {$limit}. Merge or remove old seed migrations.");
    }
}
