<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a file uploaded to a project was not kept (StoreProjectFile). The label is what the person reads.
 */
enum UploadRefusal: string
{
    case TypeNotAllowed = 'type_not_allowed';
    case ContentMismatch = 'content_mismatch';
    case StorageFull = 'storage_full';
    case Busy = 'busy';

    public function label(string $name): string
    {
        return match ($this) {
            self::TypeNotAllowed => "{$name}: formato não aceito. Envie ".FileKind::acceptedFormats().'.',
            self::ContentMismatch => "{$name}: o conteúdo não corresponde à extensão do arquivo.",
            self::StorageFull => "{$name}: o projeto não tem mais espaço para arquivos (limite de ".config('promobuilder.files.max_project_mb').' MB). Apague algum na aba Arquivos.',
            self::Busy => "{$name}: outro envio está em andamento neste projeto. Tente de novo em instantes.",
        };
    }
}
