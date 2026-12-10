<?php

declare(strict_types=1);

use App\Ai\Tools\LoadSkill;
use App\Enums\ProjectKind;
use App\Models\AgentSkill;
use App\Models\AgentSkillReference;
use App\Services\Skills\PlatformSkills;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    $this->skillsPath = temporaryDirectory('promobuilder-skills-');
    config()->set('promobuilder.agent_skills_path', $this->skillsPath);
    File::ensureDirectoryExists($this->skillsPath.'/forms');
    File::put($this->skillsPath.'/forms/SKILL.md', "---\nname: forms\ndescription: Build forms.\n---\n# Forms\nUse zod.\n");
});

it('gives the agent the instructions of a skill', function (): void {
    $tool = new LoadSkill(app(PlatformSkills::class)->forKind(ProjectKind::App), new Collection);

    expect($tool->handle(new Request(['name' => 'forms'])))->toBe("# Forms\nUse zod.");
});

it('does not load a skill of another kind of project', function (): void {
    $result = (new LoadSkill(app(PlatformSkills::class)->forKind(ProjectKind::Deck), new Collection))->handle(new Request(['name' => 'forms']));

    expect($result)->toStartWith('Error:')->toContain('forms');
});

it('answers an unknown skill with the names it can load', function (): void {
    $result = (new LoadSkill(app(PlatformSkills::class)->forKind(ProjectKind::App), new Collection))->handle(new Request(['name' => 'charts']));

    expect($result)->toStartWith('Error:')->toContain('charts')->toContain('forms');
});

it('gives the agent a catalog skill turned on in the project, framed under its own rules, with its references', function (): void {
    $skill = AgentSkill::factory()->create(['name' => 'laws-of-ux', 'body' => '# Laws of UX']);
    AgentSkillReference::factory()->for($skill, 'skill')->create(['path' => 'references/perception.md', 'content' => 'Law of Proximity']);

    $tool = new LoadSkill(app(PlatformSkills::class)->forKind(ProjectKind::App), AgentSkill::query()->withReferencePaths()->get());

    expect($tool->handle(new Request(['name' => 'laws-of-ux'])))
        ->toContain('# Laws of UX')
        ->toContain('references/perception.md')
        ->and($tool->handle(new Request(['name' => 'laws-of-ux', 'reference' => 'references/perception.md'])))->toBe('Law of Proximity');
});

it('answers an unknown reference with the ones the skill has', function (): void {
    $skill = AgentSkill::factory()->create(['name' => 'laws-of-ux']);
    AgentSkillReference::factory()->for($skill, 'skill')->create(['path' => 'references/perception.md']);
    $tool = new LoadSkill(app(PlatformSkills::class)->forKind(ProjectKind::App), AgentSkill::query()->withReferencePaths()->get());

    expect($tool->handle(new Request(['name' => 'laws-of-ux', 'reference' => 'references/nada.md'])))
        ->toStartWith('Error:')->toContain('references/perception.md')
        ->and($tool->handle(new Request(['name' => 'forms', 'reference' => 'references/x.md'])))
        ->toStartWith('Error:')->toContain('no references');
});

it('does not load a catalog skill the project has not turned on', function (): void {
    AgentSkill::factory()->create(['name' => 'laws-of-ux']);

    expect((new LoadSkill(app(PlatformSkills::class)->forKind(ProjectKind::App), new Collection))->handle(new Request(['name' => 'laws-of-ux'])))->toStartWith('Error:');
});

it('loads the platform skill when a catalog skill has the same name', function (): void {
    AgentSkill::factory()->create(['name' => 'forms', 'body' => 'Corpo do catálogo']);

    $tool = new LoadSkill(app(PlatformSkills::class)->forKind(ProjectKind::App), AgentSkill::query()->withReferencePaths()->get());

    expect($tool->handle(new Request(['name' => 'forms'])))->toBe("# Forms\nUse zod.");
});
