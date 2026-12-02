<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\FileKind;

/**
 * Validation of a file uploaded to a project, shared by the Arquivos panel and the chat attachments.
 * `extensions` checks the name the person gave; `mimes` checks the contents (a CSV reads as text).
 */
final class ProjectFileUpload
{
    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        $extensions = implode(',', FileKind::extensions());

        return [
            'required',
            'file',
            'max:'.(int) config('promobuilder.files.max_file_kb'),
            'extensions:'.$extensions,
            'mimes:'.$extensions.',txt',
        ];
    }
}
