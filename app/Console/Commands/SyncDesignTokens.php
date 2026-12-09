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

    protected $description = 'Generate the design token CSS of the project template from the Promofarma tokens snapshot';

    public function handle(GenerateDesignTokensCss $generate): int
    {
        $tokens = json_decode((string) File::get((string) config('promobuilder.design_tokens.snapshot_path')), true);

        try {
            $css = $generate->handle(is_array($tokens) ? $tokens : []);
        } catch (DesignTokensException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        // The app template's copy: every other kind of project shares it (ADR 0014).
        $target = rtrim(ProjectKind::App->templatePath(), '/').'/'.config('promobuilder.design_tokens.css_file');

        if ($this->option('check')) {
            if ((File::exists($target) ? File::get($target) : null) !== $css) {
                $this->components->error("{$target} está desatualizado. Rode php artisan promobuilder:sync-design-tokens.");

                return self::FAILURE;
            }

            $this->components->info('CSS dos tokens em dia.');

            return self::SUCCESS;
        }

        File::put($target, $css);
        $this->components->info("Gerado {$target}.");

        return self::SUCCESS;
    }
}
