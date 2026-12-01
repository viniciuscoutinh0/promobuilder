<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\DesignTokens\GenerateDesignTokensCss;
use App\Exceptions\DesignTokens\DesignTokensException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Regenerates the template's design token CSS after a new tokens.json snapshot is copied in.
 */
final class SyncDesignTokens extends Command
{
    /** @var string */
    protected $signature = 'promobuilder:sync-design-tokens
        {--check : Only check that the template CSS matches the snapshot}';

    /** @var string */
    protected $description = 'Generate the project template design token CSS from the Promofarma tokens snapshot';

    public function handle(GenerateDesignTokensCss $generate): int
    {
        $snapshot = (string) config('promobuilder.design_tokens.snapshot_path');
        $target = rtrim((string) config('promobuilder.template_path'), '/').'/'.config('promobuilder.design_tokens.css_file');

        $tokens = json_decode((string) File::get($snapshot), true);

        try {
            $css = $generate->handle(is_array($tokens) ? $tokens : []);
        } catch (DesignTokensException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('check')) {
            $current = File::exists($target) ? File::get($target) : null;
            if ($current !== $css) {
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
