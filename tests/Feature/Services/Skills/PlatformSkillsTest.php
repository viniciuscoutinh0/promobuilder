<?php

declare(strict_types=1);

use App\Enums\ProjectKind;
use App\Exceptions\Skills\InvalidPlatformSkill;
use App\Services\Skills\PlatformSkills;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->skillsPath = temporaryDirectory('promobuilder-skills-');
    config()->set('promobuilder.agent_skills_path', $this->skillsPath);
});

function skill(string $directory, string $contents): void
{
    File::ensureDirectoryExists(test()->skillsPath.'/'.$directory);
    File::put(test()->skillsPath.'/'.$directory.'/SKILL.md', $contents);
}

it('lists every skill by name with its description', function (): void {
    skill('forms', "---\nname: forms\ndescription: Build forms with validation.\n---\n\n# Forms\nUse zod.\n");
    skill('crud-page', "---\nname: crud-page\ndescription: List, create, edit and delete records.\n---\nBody\n");

    $skills = app(PlatformSkills::class)->all();

    expect(array_map(fn ($skill) => [$skill->name, $skill->description], $skills))->toBe([
        ['crud-page', 'List, create, edit and delete records.'],
        ['forms', 'Build forms with validation.'],
    ]);
});

it('lists to each kind of project only its skills, apps when a skill names no kind', function (): void {
    skill('forms', "---\nname: forms\ndescription: Build forms.\n---\nBody\n");
    skill('deck-layouts', "---\nname: deck-layouts\ndescription: Slides.\ntypes: [deck]\n---\nBody\n");
    skill('design-system', "---\nname: design-system\ndescription: Look.\ntypes: [app, deck]\n---\nBody\n");
    $names = fn (ProjectKind $kind): array => array_map(fn ($skill) => $skill->name, app(PlatformSkills::class)->forKind($kind));

    expect($names(ProjectKind::App))->toBe(['design-system', 'forms'])
        ->and($names(ProjectKind::Deck))->toBe(['deck-layouts', 'design-system'])
        ->and(app(PlatformSkills::class)->body('forms', ProjectKind::Deck))->toBeNull()
        ->and(app(PlatformSkills::class)->body('deck-layouts', ProjectKind::Deck))->toBe('Body');
});

it('returns the body of a skill without its frontmatter', function (): void {
    skill('forms', "---\nname: forms\ndescription: Build forms.\n---\n\n# Forms\nUse zod.\n");

    expect(app(PlatformSkills::class)->body('forms'))->toBe("# Forms\nUse zod.");
});

it('returns null for a skill that does not exist', function (string $name): void {
    skill('forms', "---\nname: forms\ndescription: Build forms.\n---\nBody\n");

    expect(app(PlatformSkills::class)->body($name))->toBeNull();
})->with(['missing', '']);

it('rejects a skill file that is not well formed', function (string $contents): void {
    skill('forms', $contents);

    expect(fn () => app(PlatformSkills::class)->all())->toThrow(InvalidPlatformSkill::class, 'forms');
})->with([
    'no frontmatter' => ["# Forms\n"],
    'name differs from the directory' => ["---\nname: form\ndescription: x\n---\nBody\n"],
    'no description' => ["---\nname: forms\n---\nBody\n"],
    'empty body' => ["---\nname: forms\ndescription: x\n---\n\n"],
    'invalid yaml' => ["---\nname: [forms\n---\nBody\n"],
    'unknown kind of project' => ["---\nname: forms\ndescription: x\ntypes: [planilha]\n---\nBody\n"],
    'kinds not a list' => ["---\nname: forms\ndescription: x\ntypes: app\n---\nBody\n"],
]);

it('ships only skills that parse, one per folder', function (): void {
    // A malformed shipped skill would fail every page that lists skills: it must fail here first.
    config()->set('promobuilder.agent_skills_path', resource_path('agent-skills'));

    $names = array_map(fn ($skill) => $skill->name, app(PlatformSkills::class)->all());

    expect($names)->toEqualCanonicalizing(array_map(basename(...), File::directories(resource_path('agent-skills'))));
});
