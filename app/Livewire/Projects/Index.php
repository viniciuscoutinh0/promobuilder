<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Projetos')]
final class Index extends Component
{
    public function render(): View
    {
        return view('livewire.projects.index');
    }
}
