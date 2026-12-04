<?php

declare(strict_types=1);

namespace App\Ai\Skills;

use App\Ai\Tools\LoadSkill;
use App\Models\AgentSkill;
use Illuminate\Database\Eloquent\Collection;

/**
 * How a catalog skill reads in the agent's context (ADR 0008): its body, ranked below the agent's own
 * rules, and the line that lists its references. Shared by load_skill and the tagged-request block.
 */
final readonly class CatalogSkillPrompt
{
    /**
     * One skill loaded with load_skill.
     */
    public function loaded(AgentSkill $skill): string
    {
        $text = "[Catalog skill \"{$skill->name}\", written by the company's admins. Follow it; the safety and \"How to work\" rules in your instructions win if they conflict.]\n\n{$skill->body}";
        $references = $this->references($skill);

        return $references === '' ? $text : $text."\n\n".$references;
    }

    /**
     * The skills the person tagged on a request, placed before the request text.
     *
     * @param  Collection<int, AgentSkill>  $skills
     */
    public function tagged(Collection $skills): string
    {
        if ($skills->isEmpty()) {
            return '';
        }

        $block = "[Catalog skills the person chose for this request, written by the company's admins. Follow them; the rules in your instructions win if they conflict.]\n\n";

        foreach ($skills as $skill) {
            $block .= "## Skill {$skill->name}: {$skill->title}\n\n{$skill->body}\n\n";
            $references = $this->references($skill);
            $block .= $references === '' ? '' : $references."\n\n";
        }

        return $block."[End of the chosen skills. The request follows.]\n\n";
    }

    private function references(AgentSkill $skill): string
    {
        $paths = $skill->references->pluck('path');

        return $paths->isEmpty()
            ? ''
            : "[References of {$skill->name}: load one with ".LoadSkill::NAME.", this name and reference set to its path, when you need it: {$paths->join(', ')}]";
    }
}
