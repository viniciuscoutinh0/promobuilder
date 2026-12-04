<?php

declare(strict_types=1);

use App\Enums\SkillPackageProblem;
use App\Exceptions\Skills\InvalidSkillPackage;
use App\Services\Skills\SkillPackageLimits;
use App\Services\Skills\SkillPackageReader;
use Illuminate\Support\Facades\File;

/**
 * This process's folder for the packages, removed after each test.
 */
function skillPackageFolder(): string
{
    return sys_get_temp_dir().'/skill-packages-'.getmypid();
}

beforeEach(fn () => File::ensureDirectoryExists(skillPackageFolder()));

afterEach(fn () => File::deleteDirectory(skillPackageFolder()));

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
    $path = tempnam(skillPackageFolder(), 'skill-');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    foreach ($files as $name => $contents) {
        $zip->addFromString($name, $contents);
    }

    $zip->close();

    return $path;
}

const VALID_SKILL = "---\nname: tom-de-voz\ndescription: Escreva no tom da marca.\n---\n\n# Tom de voz\nUse você.\n";

it('reads a SKILL.md at the root, takes the title from the name and lists the files it leaves out', function (): void {
    $package = app(SkillPackageReader::class)->read(skillZip([
        'SKILL.md' => VALID_SKILL,
        'references/exemplos.txt' => 'Olá, tudo bem?',
        'references/logo.png' => 'binary',
        'scripts/run.sh' => 'echo',
        '__MACOSX/._SKILL.md' => 'meta',
    ]));

    expect($package->name)->toBe('tom-de-voz')
        ->and($package->title)->toBe('Tom De Voz')
        ->and(array_map(fn ($reference) => $reference->path, $package->references))->toBe(['references/exemplos.txt'])
        ->and($package->ignored)->toBe(['references/logo.png', 'scripts/run.sh']);
});

it('refuses a package it cannot use', function (array $files, SkillPackageProblem $problem, ?string $detail): void {
    try {
        app(SkillPackageReader::class)->read(skillZip($files));
        $this->fail('The package was accepted.');
    } catch (InvalidSkillPackage $exception) {
        expect($exception->problem)->toBe($problem)->and($exception->detail)->toBe($detail);
    }
})->with([
    'no SKILL.md' => [['README.md' => 'oi'], SkillPackageProblem::MissingSkillFile, null],
    'no description' => [['SKILL.md' => "---\nname: x\n---\nCorpo\n"], SkillPackageProblem::MalformedSkillFile, '"description" is required.'],
    'empty body' => [['SKILL.md' => "---\nname: x\ndescription: y\n---\n\n"], SkillPackageProblem::MalformedSkillFile, 'the body is empty.'],
    'SKILL.md too large' => [['SKILL.md' => VALID_SKILL.str_repeat('a', SkillPackageLimits::MAX_BODY_BYTES)], SkillPackageProblem::SkillFileTooLarge, 'SKILL.md'],
    'reference too large' => [['SKILL.md' => VALID_SKILL, 'references/big.md' => str_repeat('a', SkillPackageLimits::MAX_REFERENCE_BYTES + 1)], SkillPackageProblem::ReferenceTooLarge, 'references/big.md'],
    'too many references' => [['SKILL.md' => VALID_SKILL] + array_combine(
        array_map(fn (int $i): string => "references/r{$i}.md", range(1, SkillPackageLimits::MAX_REFERENCES + 1)),
        array_fill(0, SkillPackageLimits::MAX_REFERENCES + 1, 'texto'),
    ), SkillPackageProblem::TooManyReferences, null],
    'reference not UTF-8' => [['SKILL.md' => VALID_SKILL, 'references/latin1.md' => "caf\xE9"], SkillPackageProblem::NotText, 'references/latin1.md'],
]);

it('refuses a file that is not a zip', function (): void {
    $path = tempnam(skillPackageFolder(), 'skill-');
    file_put_contents($path, 'not a zip');

    expect(fn () => app(SkillPackageReader::class)->read($path))->toThrow(InvalidSkillPackage::class, 'not a readable zip');
});

it('leaves out a reference whose path the form would refuse', function (): void {
    $package = app(SkillPackageReader::class)->read(skillZip([
        'SKILL.md' => VALID_SKILL,
        'references/Guia Rápido.MD' => 'texto',
    ]));

    expect($package->references)->toBe([])->and($package->ignored)->toBe(['references/Guia Rápido.MD']);
});
