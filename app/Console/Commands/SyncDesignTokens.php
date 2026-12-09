<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\DesignTokens\GenerateDesignTokensCss;
use App\Enums\ProjectKind;
use App\Exceptions\DesignTokens\DesignTokensException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Regenerates the template's design token CSS after a new tokens.json snapshot is copied in.
 */
final class SyncDesignTokens extends Command
{
    protected $signature = 'promobuilder:sync-design-tokens
        {--check : Only check that the template CSS matches the snapshot}';

    protected $description = 'Generate the design token CSS of every project template from the Promofarma tokens snapshot';

    public function handle(GenerateDesignTokensCss $generate): int
    {
        $tokens = json_decode((string) File::get((string) config('promobuilder.design_tokens.snapshot_path')), true);

        try {
            $css = $generate->handle(is_array($tokens) ? $tokens : []);
        } catch (DesignTokensException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        // Every kind of project gets the same design system (ADR 0014).
        $targets = array_map(
            fn (ProjectKind $kind): string => rtrim($kind->templatePath(), '/').'/'.config('promobuilder.design_tokens.css_file'),
            ProjectKind::cases(),
        );

        if ($this->option('check')) {
            $stale = array_filter($targets, fn (string $target): bool => (File::exists($target) ? File::get($target) : null) !== $css);
            foreach ($stale as $target) {
                $this->components->error("{$target} está desatualizado. Rode php artisan promobuilder:sync-design-tokens.");
            }

            if ($stale !== []) {
                return self::FAILURE;
            }

            $this->components->info('CSS dos tokens em dia.');

            return self::SUCCESS;
        }

        foreach ($targets as $target) {
            File::put($target, $css);
            $this->components->info("Gerado {$target}.");
        }

        return self::SUCCESS;
    }
}
