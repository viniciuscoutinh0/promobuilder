<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FileKind;
use App\Enums\ProjectFileStatus;
use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectFile>
 */
final class ProjectFileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'uploaded_by' => null,
            'name' => 'briefing.docx',
            'extension' => 'docx',
            'kind' => FileKind::Document,
            'size' => 1024,
            'path' => 'project-files/'.fake()->uuid().'.docx',
            'status' => ProjectFileStatus::Ready,
            'summary' => null,
            'content' => null,
            'error' => null,
        ];
    }

    public function processing(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => ProjectFileStatus::Processing]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => ProjectFileStatus::Failed, 'error' => 'Não foi possível ler.']);
    }

    public function image(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'tela.png', 'extension' => 'png', 'kind' => FileKind::Image, 'path' => 'project-files/'.fake()->uuid().'.png',
        ]);
    }
}
