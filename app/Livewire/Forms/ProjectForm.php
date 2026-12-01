<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use Livewire\Attributes\Validate;
use Livewire\Form;

final class ProjectForm extends Form
{
    #[Validate('required|string|max:80')]
    public string $name = '';

    #[Validate('nullable|string|max:4000')]
    public string $prompt = '';
}
