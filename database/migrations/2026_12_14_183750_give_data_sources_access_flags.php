<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Access to company data moves from the project to the person (ADR 0020): a grant belongs to the
 * owner and counts in all their projects, and a free source is added to a project without a grant.
 */
return new class extends Migration
{
    /** The most open state wins when one owner had several for one source. */
    private const array RANK = ['approved' => 3, 'pending' => 2, 'rejected' => 1];

    public function up(): void
    {
        foreach (['datasets', 'named_queries'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->boolean('is_restricted')->default(true);
                $table->boolean('is_global')->default(true);
            });
        }

        Schema::create('data_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Dataset or named query (morph alias); no FK so a source can be retired without losing history.
            $table->string('grantable_type', 30);
            $table->unsignedBigInteger('grantable_id');
            $table->string('status', 20);
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable()->index();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'grantable_type', 'grantable_id']);
            $table->index(['grantable_type', 'grantable_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('project_data_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('grantable_type', 30);
            $table->unsignedBigInteger('grantable_id');
            $table->timestamps();

            $table->unique(['project_id', 'grantable_type', 'grantable_id']);
            $table->index(['grantable_type', 'grantable_id']);
        });

        $best = [];

        foreach (DB::table('project_data_grants')->join('projects', 'projects.id', '=', 'project_data_grants.project_id')
            ->orderBy('project_data_grants.id')
            ->get(['projects.owner_id', 'project_data_grants.*']) as $grant) {
            $key = "{$grant->owner_id}:{$grant->grantable_type}:{$grant->grantable_id}";

            if (! isset($best[$key]) || self::RANK[$grant->status] > self::RANK[$best[$key]->status]) {
                $best[$key] = $grant;
            }
        }

        foreach (array_chunk(array_values($best), 200) as $chunk) {
            DB::table('data_grants')->insert(array_map(fn (object $grant): array => [
                'user_id' => $grant->owner_id,
                'grantable_type' => $grant->grantable_type,
                'grantable_id' => $grant->grantable_id,
                'status' => $grant->status,
                'reason' => $grant->reason,
                'decided_by' => $grant->decided_by,
                'decided_at' => $grant->decided_at,
                'created_at' => $grant->created_at,
                'updated_at' => $grant->updated_at,
            ], $chunk));
        }

        Schema::drop('project_data_grants');
    }

    public function down(): void
    {
        Schema::create('project_data_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('grantable_type', 30);
            $table->unsignedBigInteger('grantable_id');
            $table->string('status', 20);
            $table->text('reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('decided_by')->nullable()->index();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'grantable_type', 'grantable_id'], 'project_data_grants_unique');
            $table->index(['status', 'created_at']);
        });

        // A person's grant goes back to each project they own, and a free source added to a project
        // becomes an approved grant of that project. Lossy: a grant of someone with no project, and the
        // reach of an open source, have no per-project form and are dropped.
        foreach (DB::table('data_grants')->join('projects', 'projects.owner_id', '=', 'data_grants.user_id')
            ->get(['projects.id as project_id', 'data_grants.*']) as $grant) {
            DB::table('project_data_grants')->insert([
                'project_id' => $grant->project_id,
                'grantable_type' => $grant->grantable_type,
                'grantable_id' => $grant->grantable_id,
                'status' => $grant->status,
                'reason' => $grant->reason,
                'requested_by' => $grant->user_id,
                'decided_by' => $grant->decided_by,
                'decided_at' => $grant->decided_at,
                'created_at' => $grant->created_at,
                'updated_at' => $grant->updated_at,
            ]);
        }

        foreach (DB::table('project_data_sources')->get() as $use) {
            DB::table('project_data_grants')->insertOrIgnore([
                'project_id' => $use->project_id,
                'grantable_type' => $use->grantable_type,
                'grantable_id' => $use->grantable_id,
                'status' => 'approved',
                'created_at' => $use->created_at,
                'updated_at' => $use->updated_at,
            ]);
        }

        Schema::drop('project_data_sources');
        Schema::drop('data_grants');

        foreach (['datasets', 'named_queries'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn(['is_restricted', 'is_global']);
            });
        }
    }
};
