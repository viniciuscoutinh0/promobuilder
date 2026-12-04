<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * projects.owner_id is the only record of who owns a project; project_members keeps the people
 * the owner shared it with.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('project_members')->where('role', 'owner')->delete();
    }

    public function down(): void
    {
        DB::table('project_members')->insertUsing(
            ['project_id', 'user_id', 'role', 'created_at', 'updated_at'],
            DB::table('projects')
                ->select(['id', 'owner_id'])
                ->selectRaw('? as role', ['owner'])
                ->addSelect(['created_at', 'updated_at'])
                ->whereNotExists(fn (Builder $members) => $members
                    ->from('project_members')
                    ->whereColumn('project_members.project_id', 'projects.id')
                    ->whereColumn('project_members.user_id', 'projects.owner_id')),
        );
    }
};
