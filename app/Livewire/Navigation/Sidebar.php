<?php

declare(strict_types=1);

namespace App\Livewire\Navigation;

use App\Actions\Assessments\DismissAiCallout;
use App\Models\Project;
use App\Queries\Admin\PendingGrantsCountQuery;
use App\Queries\Assessments\AssessmentsAvailableQuery;
use App\Queries\Projects\ProjectLinksForUserQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The app navigation (docs/design.md, "Layout inspirado no Lovable").
 */
final class Sidebar extends Component
{
    /**
     * The project page starts with the sidebar collapsed, without touching the saved preference.
     */
    #[Locked]
    public bool $compact = false;

    /** Whether the AI assessment flyout was opened on this page. */
    public bool $assessmentMounted = false;

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return app(ProjectLinksForUserQuery::class)->handle(Auth::user());
    }

    #[On('project::changed')]
    public function refreshProjects(): void
    {
        unset($this->projects);
    }

    #[Computed]
    public function assessmentsAvailable(): bool
    {
        return app(AssessmentsAvailableQuery::class)->handle();
    }

    /**
     * The invitation to the AI assessment, until the person finishes one or closes it.
     */
    #[Computed]
    public function showAiCallout(): bool
    {
        $user = Auth::user();

        return $this->assessmentsAvailable
            && $user->ai_callout_dismissed_at === null
            && ! $user->aiAssessments()->whereNotNull('level')->exists();
    }

    /** The first conclusion ends the invitation at once, not on the next page. */
    #[On('ai-assessment-rewarded')]
    public function refreshAiCallout(): void
    {
        unset($this->showAiCallout);
    }

    public function openAssessment(): void
    {
        if ($this->assessmentMounted) {
            $this->dispatch('open-ai-assessment');
        }

        $this->assessmentMounted = true;
    }

    public function dismissAiCallout(): void
    {
        app(DismissAiCallout::class)->handle(Auth::user());
        unset($this->showAiCallout);
    }

    #[Computed]
    public function pendingGrants(): int
    {
        return Gate::allows('admin') ? app(PendingGrantsCountQuery::class)->handle() : 0;
    }

    /**
     * The admin pages in groups. A group opens on the page of one of its items, or while one of them
     * has something waiting (a badge).
     *
     * @return list<array{heading: string, icon: string, expanded: bool, items: list<array{label: string, href: string, current: bool, badge: ?int, ariaLabel: ?string}>}>
     */
    #[Computed]
    public function adminMenu(): array
    {
        $item = fn (string $label, string $route, ?string $current = null): array => [
            'label' => $label,
            'href' => route($route),
            'current' => request()->routeIs($current ?? $route),
            'badge' => null,
            'ariaLabel' => null,
        ];
        $grants = $this->pendingGrants;

        $groups = [
            ['heading' => 'Pessoas', 'icon' => 'users', 'items' => [
                $item('Usuários', 'admin.users.index', 'admin.users.*'),
                $item('Grupos', 'admin.groups'),
                $item('Níveis em IA', 'admin.assessments'),
            ]],
            ['heading' => 'Dados', 'icon' => 'circle-stack', 'items' => [
                $item('Conexões', 'admin.connections'),
                $item('Datasets', 'admin.datasets'),
                $item('Queries', 'admin.queries'),
                [...$item('Acessos', 'admin.grants'), ...($grants > 0 ? ['badge' => $grants, 'ariaLabel' => "Acessos, {$grants} pedidos aguardando"] : [])],
            ]],
            ['heading' => 'Apps', 'icon' => 'envelope', 'items' => [
                $item('E-mail dos apps', 'admin.emails'),
            ]],
            ['heading' => 'Agente de IA', 'icon' => 'sparkles', 'items' => [
                $item('Modelos de IA', 'admin.models'),
                $item('Habilidades', 'admin.skills'),
                $item('Análise dos chats', 'admin.chats.index', 'admin.chats.*'),
                $item('Nakanos', 'admin.nakanos'),
                $item('Feedback', 'admin.feedback'),
            ]],
        ];

        return array_map(fn (array $group): array => [
            ...$group,
            'expanded' => collect($group['items'])->contains(fn (array $item): bool => $item['current'] || $item['badge'] !== null),
        ], $groups);
    }

    public function render(): View
    {
        return view('livewire.navigation.sidebar');
    }
}
