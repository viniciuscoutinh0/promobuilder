<?php

declare(strict_types=1);

namespace App\Services\Evals;

use App\Data\Evals\EvalCaseData;
use App\Exceptions\Evals\InvalidEvalCase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the eval cases: one YAML file per case, named after its slug.
 */
final readonly class EvalCases
{
    /**
     * @param  list<string>  $only  Slugs to keep; empty keeps every case.
     * @return list<EvalCaseData>
     */
    public function load(string $directory, array $only = []): array
    {
        $files = [];
        foreach (File::glob(rtrim($directory, '/').'/*.yaml') as $file) {
            $files[basename($file, '.yaml')] = $file;
        }
        ksort($files);

        foreach ($only as $slug) {
            if (! isset($files[$slug])) {
                throw InvalidEvalCase::missing($slug);
            }
        }

        $cases = [];
        foreach ($files as $slug => $file) {
            if ($only !== [] && ! in_array($slug, $only, true)) {
                continue;
            }

            try {
                $data = Yaml::parseFile($file);
            } catch (ParseException $exception) {
                throw InvalidEvalCase::for($slug, $exception->getMessage());
            }

            $cases[] = EvalCaseData::fromArray($slug, $data);
        }

        return $cases;
    }
}
