<?php

declare(strict_types=1);

use App\Enums\AiLevel;
use App\Livewire\Admin\Assessments;
use App\Models\AiAssessment;
use App\Models\User;
use Livewire\Livewire;

it('lists the people with their level, department and interest', function (): void {
    $assessment = AiAssessment::factory()
        ->for(User::factory()->state(['name' => 'Ana Souza', 'department' => 'Comercial']))
        ->finished(AiLevel::Intermediate)
        ->create(['interest' => 'Dashboards de vendas']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Assessments::class)
        ->assertSee('Ana Souza')
        ->assertSee('Comercial')
        ->assertSee('Intermediário')
        ->assertSee('Dashboards de vendas');
});

it('filters by level', function (): void {
    AiAssessment::factory()->for(User::factory()->state(['name' => 'Bruno Lima']))->finished(AiLevel::Beginner)->create();
    AiAssessment::factory()->for(User::factory()->state(['name' => 'Carla Dias']))->finished(AiLevel::Advanced)->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Assessments::class)
        ->set('filters.level', AiLevel::Advanced->value)
        ->assertSee('Carla Dias')
        ->assertDontSee('Bruno Lima');
});

it('is for admins only', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.assessments'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.assessments'))->assertOk();
});
