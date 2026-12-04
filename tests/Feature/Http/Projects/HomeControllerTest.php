<?php

declare(strict_types=1);

use App\Models\User;

it('starts creators on the new project screen and everyone else on their projects', function (): void {
    $this->actingAs(User::factory()->creator()->create())->get('/')->assertRedirect(route('projects.create'));
    $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('projects.index'));
});
