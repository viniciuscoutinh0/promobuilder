<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Evals\ResolveEvalUser;
use App\Actions\Evals\RunEvalCase;
use App\Data\Evals\EvalResultData;
use App\Enums\AgentModelRole;
use App\Enums\EvalMetric;
use App\Exceptions\Evals\EvalException;
use App\Queries\Ai\AgentModelQuery;
use App\Services\Evals\EvalCases;
use App\Services\Evals\EvalReports;
use Illuminate\Console\Command;

/**
 * Measures the coding agent on fixed cases with the real model. Spends tokens: never run it in CI.
 * Run as `QUEUE_CONNECTION=sync php artisan promobuilder:eval` so builds and auto-fixes run inline.
 */
final class RunEvals extends Command
{
    protected $signature = 'promobuilder:eval
        {--case=* : Slug of a case to run (file name without .yaml); repeat for more. Default: every case}
        {--force : Run without asking for confirmation}';

    protected $description = 'Run the agent eval cases with the real model and save a report';

    public function handle(EvalCases $cases, ResolveEvalUser $resolveUser, RunEvalCase $runCase, EvalReports $reports, AgentModelQuery $agentModels): int
    {
        try {
            /** @var list<string> $only */
            $only = array_values((array) $this->option('case'));
            $selected = $cases->load((string) config('promobuilder.evals.cases_path'), $only);
        } catch (EvalException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $count = count($selected);
        if ($count === 0) {
            $this->components->warn('Nenhum caso de eval encontrado.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Rodar {$count} casos com o modelo real? Isso gasta tokens.")) {
            return self::FAILURE;
        }

        $user = $resolveUser->handle((string) config('promobuilder.evals.user_email'));
        $results = [];
        $failed = false;

        foreach ($selected as $case) {
            $this->components->info("Caso {$case->slug}: {$case->name}");

            try {
                $results[] = $result = $runCase->handle($case, $user);
            } catch (EvalException $exception) {
                $this->components->error($exception->getMessage());
                $failed = true;

                break;
            }

            $this->line('  '.($result->passed() ? 'passou' : 'falhou')." em {$result->seconds}s");
        }

        if ($results === []) {
            return self::FAILURE;
        }

        $this->table(
            ['Caso', 'Passou', ...array_map(fn (EvalMetric $metric): ?string => $metric->column(), EvalMetric::columns()), 'Falhas'],
            array_map(fn (EvalResultData $result): array => [
                $result->slug,
                $result->passed() ? 'sim' : 'não',
                ...array_map(fn (EvalMetric $metric): string => $metric->cell($result), EvalMetric::columns()),
                implode('; ', array_filter([...$result->failedExpectations, $result->error])),
            ], $results),
        );

        $directory = (string) config('promobuilder.evals.reports_path');
        $path = $reports->save($directory, $results, [
            'code' => (string) $agentModels->handle(AgentModelRole::Code)?->name,
            'smart' => (string) $agentModels->handle(AgentModelRole::Autofix)?->name,
        ]);
        $totals = $reports->totals($results);
        $this->components->info("{$totals['passed']}/{$totals['cases']} casos passaram. Relatório: {$path}");

        $previous = $reports->previous($directory, $path);
        if ($previous !== null) {
            $this->line("Comparado com {$previous['file']}:");
            $this->table(['Métrica', 'Antes', 'Agora'], array_map(
                fn (string $metric): array => [$metric, $previous['totals'][$metric] ?? '-', $totals[$metric]],
                array_keys($totals),
            ));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
