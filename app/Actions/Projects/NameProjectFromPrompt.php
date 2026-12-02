<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use Illuminate\Support\Str;

/**
 * A short project name taken from the first request, so creating a project needs no name field.
 * The person renames it later if they want.
 */
final readonly class NameProjectFromPrompt
{
    private const int MAX_WORDS = 6;

    /**
     * "Quero um app de", "Crie uma tela de"...: the part of a request that says nothing about the app.
     */
    private const string OPENING = '/^(?:(?:eu\s+)?(?:quero|queria|preciso|precisamos|gostaria|crie|criar|cria|fa[cç]a|fazer|construa|construir|monte|montar|desenvolva)\s+)?(?:de\s+)?(?:uma|um)?\b\s*(?:(?:app|aplicativo|aplica[cç][aã]o|sistema|tela|site|ferramenta)\s+)?(?:de|para|com)?\s*/iu';

    private const array TRAILING = ['a', 'o', 'as', 'os', 'de', 'da', 'do', 'das', 'dos', 'e', 'em', 'na', 'no', 'nas', 'nos', 'por', 'para', 'com', 'um', 'uma'];

    public function handle(string $prompt): string
    {
        $sentence = Str::of(trim($prompt))->before("\n")->squish()->explode('.')->first() ?? '';
        $rest = trim((string) preg_replace(self::OPENING, '', $sentence));
        $words = array_slice(preg_split('/\s+/u', $rest, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_WORDS);

        while ($words !== [] && in_array(mb_strtolower((string) end($words)), self::TRAILING, true)) {
            array_pop($words);
        }

        if ($words === []) {
            return 'Novo projeto';
        }

        return Str::ucfirst(Str::limit(implode(' ', $words), 60, ''));
    }
}
