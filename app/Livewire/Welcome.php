<?php

declare(strict_types=1);

namespace App\Livewire;

use Composer\InstalledVersions;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Bem-vindo')]
final class Welcome extends Component
{
    /**
     * Versions read from the installed packages, so the page never claims a version the project does not have.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function versions(): array
    {
        $packages = [
            'php' => null,
            'laravel/framework' => 'laravel',
            'livewire/livewire' => 'livewire',
            'livewire/flux-pro' => 'flux',
            'tailwindcss' => null,
            'pestphp/pest' => 'pest',
            'nunomaduro/essentials' => 'essentials',
        ];

        $versions = ['php' => PHP_VERSION];

        foreach ($packages as $package => $label) {
            if ($label === null) {
                continue;
            }

            $versions[$label] = InstalledVersions::isInstalled($package)
                ? ltrim((string) InstalledVersions::getPrettyVersion($package), 'v')
                : 'n/a';
        }

        $versions['tailwind'] = $this->tailwindVersion();
        $versions['database'] = config('database.default');

        return $versions;
    }

    public function render(): View
    {
        return view('livewire.welcome');
    }

    private function tailwindVersion(): string
    {
        $manifest = base_path('node_modules/tailwindcss/package.json');

        if (! is_readable($manifest)) {
            return 'n/a';
        }

        /** @var array{version?: string} $package */
        $package = json_decode((string) file_get_contents($manifest), true) ?: [];

        return $package['version'] ?? 'n/a';
    }
}
