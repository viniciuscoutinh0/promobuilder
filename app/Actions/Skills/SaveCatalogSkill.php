<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Data\Skills\CatalogSkillData;
use App\Data\Skills\SkillReferenceData;
use App\Models\AgentSkill;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates or updates a catalog skill. References and groups are replaced as a whole.
 */
final readonly class SaveCatalogSkill
{
    public function handle(?AgentSkill $skill, CatalogSkillData $data, User $actor): AgentSkill
    {
        return DB::transaction(function () use ($skill, $data, $actor): AgentSkill {
            $skill ??= new AgentSkill(['created_by' => $actor->id]);

            $skill->fill([
                'name' => $data->name,
                'title' => $data->title,
                'description' => $data->description,
                'body' => $data->body,
                'is_active' => $data->isActive,
                'updated_by' => $actor->id,
            ])->save();

            $skill->references()->delete();
            $skill->references()->createMany(array_map(
                fn (SkillReferenceData $reference): array => ['path' => $reference->path, 'content' => $reference->content],
                $data->references,
            ));
            $skill->groups()->sync($data->groupIds);

            return $skill;
        });
    }
}
