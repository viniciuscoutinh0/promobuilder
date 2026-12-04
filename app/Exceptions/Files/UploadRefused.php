<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

use App\Enums\UploadRefusal;

/**
 * StoreProjectFile did not keep an upload. The boundary tells the person `reason()->label($name)`.
 */
abstract class UploadRefused extends FilesException
{
    abstract public function reason(): UploadRefusal;
}
