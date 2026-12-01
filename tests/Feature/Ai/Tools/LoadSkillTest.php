<?php

declare(strict_types=1);

use App\Ai\Skills\AgentSkills;
use App\Ai\Tools\LoadSkill;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    $this->skillsPath = sys_get_temp_dir().'/promobuilder-skills-'.uniqid();
    config()->set('promobuilder.agent_skills_path', $this->skillsPath);
    File::ensureDirectoryExists($this->skillsPath.'/forms');
    File::put($this->skillsPath.'/forms/SKILL.md', "---\nname: forms\ndescription: Build forms.\n---\n# Forms\nUse zod.\n");
});

afterEach(function (): void {
    File::deleteDirectory($this->skillsPath);
});

it('gives the agent the instructions of a skill', function (): void {
    $tool = new LoadSkill(app(AgentSkills::class));

    expect($tool->name())->toBe('load_skill')
        ->and($tool->handle(new Request(['name' => 'forms'])))->toBe("# Forms\nUse zod.");
});

it('answers an unknown skill with the names it can load', function (): void {
    $result = (new LoadSkill(app(AgentSkills::class)))->handle(new Request(['name' => 'charts']));

    expect($result)->toStartWith('Error:')->toContain('charts')->toContain('forms');
});
