<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\FileKind;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * A file uploaded to a project must be of a kind the agent reads (docs/design.md, "Arquivos do
 * projeto"). Old Office formats get a hint to save in the new one. StoreProjectFile also checks
 * that the contents match the extension.
 */
final class ProjectFileUpload implements ValidationRule
{
    /**
     * The full rule set of an upload field, shared by the Arquivos panel and the chat attachments.
     *
     * @return list<mixed>
     */
    public static function rules(): array
    {
        return ['required', 'file', 'max:'.(int) config('promobuilder.files.max_file_kb'), new self];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $extension = $value instanceof UploadedFile ? strtolower($value->getClientOriginalExtension()) : '';

        if ($extension === 'doc' || $extension === 'ppt') {
            $fail(__('Files of type .:extension are not accepted: save as .:format and upload again.', ['extension' => $extension, 'format' => $extension.'x']));

            return;
        }

        if (FileKind::fromExtension($extension) === null) {
            $fail(__('Format not accepted. Upload Excel (.xlsx, .xls, .csv), Word (.docx), PowerPoint (.pptx), PDF or images.'));
        }
    }
}
