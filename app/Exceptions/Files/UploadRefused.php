<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

use App\Enums\UploadRefusal;

/**
 * An upload that was not kept. The boundary tells the person `reason()->label($name)`.
 */
abstract class UploadRefused extends FilesException
{
    abstract public function reason(): UploadRefusal;
}
