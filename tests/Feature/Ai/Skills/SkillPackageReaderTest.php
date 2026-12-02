<?php

declare(strict_types=1);

use App\Ai\Skills\SkillPackageReader;
use App\Exceptions\Skills\InvalidSkillPackage;

it('reads the laws-of-ux package with its five references', function (): void {
    $package = app(SkillPackageReader::class)->read(base_path('tests/fixtures/skills/laws-of-ux.zip'));

    expect($package->name)->toBe('laws-of-ux')
        ->and($package->title)->toBe('Laws Of Ux')
        ->and($package->description)->toStartWith('Apply the 30 Laws of UX')
        ->and($package->body)->toStartWith('# Laws of UX')
        ->and(array_map(fn ($reference) => $reference->path, $package->references))->toBe([
            'references/cognition.md',
            'references/decision.md',
            'references/interaction.md',
            'references/perception.md',
            'references/simplicity.md',
        ])
        ->and($package->references[0]->content)->toContain('Cognitive Load')
        ->and($package->ignored)->toBe([]);
});

/**
 * @param  array<string, string>  $files
 */
function skillZip(array $files): string
{
    $path = tempnam(sys_get_temp_dir(), 'skill-').'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    foreach ($files as $name => $contents) {
        $zip->addFromString($name, $contents);
    }

    $zip->close();

    return $path;
}

const VALID_SKILL = "---\nname: tom-de-voz\ndescription: Escreva no tom da marca.\ntitle: Tom de voz\n---\n\n# Tom de voz\nUse você.\n";

it('reads a SKILL.md at the root, takes the title from the frontmatter and lists the files it leaves out', function (): void {
    $package = app(SkillPackageReader::class)->read(skillZip([
        'SKILL.md' => VALID_SKILL,
        'references/exemplos.txt' => 'Olá, tudo bem?',
        'references/logo.png' => 'binary',
        'scripts/run.sh' => 'echo',
        '__MACOSX/._SKILL.md' => 'meta',
    ]));

    expect($package->name)->toBe('tom-de-voz')
        ->and($package->title)->toBe('Tom de voz')
        ->and(array_map(fn ($reference) => $reference->path, $package->references))->toBe(['references/exemplos.txt'])
        ->and($package->ignored)->toBe(['references/logo.png', 'scripts/run.sh']);
});

it('refuses a package it cannot use', function (array $files, string $message): void {
    expect(fn () => app(SkillPackageReader::class)->read(skillZip($files)))
        ->toThrow(InvalidSkillPackage::class, $message);
})->with([
    'no SKILL.md' => [['README.md' => 'oi'], 'precisa ter um SKILL.md'],
    'no description' => [['SKILL.md' => "---\nname: x\n---\nCorpo\n"], '"description" is required'],
    'empty body' => [['SKILL.md' => "---\nname: x\ndescription: y\n---\n\n"], 'the body is empty'],
    'SKILL.md too large' => [['SKILL.md' => VALID_SKILL.str_repeat('a', 20 * 1024)], 'SKILL.md passa de 20 KB'],
    'reference too large' => [['SKILL.md' => VALID_SKILL, 'references/big.md' => str_repeat('a', 50 * 1024 + 1)], 'references/big.md passa de 50 KB'],
    'too many references' => [['SKILL.md' => VALID_SKILL] + array_combine(
        array_map(fn (int $i): string => "references/r{$i}.md", range(1, 21)),
        array_fill(0, 21, 'texto'),
    ), 'mais de 20 referências'],
    'reference not UTF-8' => [['SKILL.md' => VALID_SKILL, 'references/latin1.md' => "caf\xE9"], 'não é texto UTF-8'],
]);

it('refuses a file that is not a zip', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'skill-');
    file_put_contents($path, 'not a zip');

    expect(fn () => app(SkillPackageReader::class)->read($path))->toThrow(InvalidSkillPackage::class, 'Não foi possível abrir');
});

it('leaves out a reference whose path the form would refuse', function (): void {
    $package = app(SkillPackageReader::class)->read(skillZip([
        'SKILL.md' => VALID_SKILL,
        'references/Guia Rápido.MD' => 'texto',
    ]));

    expect($package->references)->toBe([])->and($package->ignored)->toBe(['references/Guia Rápido.MD']);
});
