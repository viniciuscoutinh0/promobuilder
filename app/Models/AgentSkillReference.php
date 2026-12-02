<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AgentSkillReferenceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file under a catalog skill's references/, read by the agent on demand.
 */
final class AgentSkillReference extends Model
{
    /** @use HasFactory<AgentSkillReferenceFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<AgentSkill, $this>
     */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(AgentSkill::class, 'agent_skill_id');
    }
}
