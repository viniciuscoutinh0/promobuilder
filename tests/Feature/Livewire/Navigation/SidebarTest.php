<?php

declare(strict_types=1);

use App\Livewire\Assessments\Show;
use App\Livewire\Navigation\Sidebar;
use App\Models\AiAssessment;
use App\Models\DataGrant;
use App\Models\Project;
use App\Models\User;
use Livewire\Livewire;

it('shows admins how many data access requests wait for them', function (): void {
    DataGrant::factory()->count(2)->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Sidebar::class)
        ->assertSeeHtml('Acessos, 2 pedidos aguardando');
});

it('shows no request count when nothing waits or to people who are not admins', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Sidebar::class)
        ->assertDontSeeHtml('pedidos aguardando');

    DataGrant::factory()->create();

    Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
        ->assertDontSeeHtml('pedidos aguardando')
        ->assertDontSeeHtml(route('admin.grants'));
});

it('lists the five most recent projects and searches all of them', function (): void {
    $user = User::factory()->create();
    foreach (range(1, 6) as $day) {
        Project::factory()->for($user, 'owner')->create(['name' => "Projeto {$day}", 'updated_at' => now()->subDays($day)]);
    }

    Livewire::actingAs($user)->test(Sidebar::class)
        ->assertSeeInOrder(['Recentes', 'Projeto 1', 'Projeto 5', 'Buscar projetos', 'Projeto 6']);
});

it('groups the admin pages into people, data, apps and the AI agent', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Sidebar::class)
        ->assertSeeInOrder(['Admin', 'Pessoas', 'Usuários', 'Grupos', 'Dados', 'Conexões', 'Datasets', 'Queries', 'Acessos', 'Apps', 'E-mail dos apps', 'Agente de IA', 'Modelos de IA', 'Habilidades', 'Análise dos chats', 'Nakanos', 'Feedback']);
});

/**
 * The admin menu groups that render open, by heading.
 *
 * @return list<string>
 */
function openAdminGroups(string $html): array
{
    $open = [];
    foreach (array_slice(explode('<ui-disclosure', $html), 1) as $group) {
        $group = strstr($group, '</ui-disclosure>', true);
        $tag = strstr($group, '>', true);
        if (preg_match('/\sopen\s/', $tag) === 1 && preg_match('/Pessoas|Dados|Agente de IA/', $group, $heading) === 1) {
            $open[] = $heading[0];
        }
    }

    return $open;
}

it('opens the admin group of the current page, and Dados while access requests wait', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    expect(openAdminGroups($this->get(route('admin.chats.index'))->getContent()))->toBe(['Agente de IA']);

    DataGrant::factory()->create();

    expect(openAdminGroups($this->get(route('admin.users.index'))->getContent()))->toBe(['Pessoas', 'Dados']);
});

describe('the AI assessment', function (): void {
    usesConfiguredAi();

    it('links Aprender IA and invites people who never finished an assessment', function (): void {
        Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
            ->assertSee('Aprender IA')
            ->assertSee('Descubra o seu nível em IA');
    });

    it('stops inviting once an assessment is finished', function (): void {
        $assessment = AiAssessment::factory()->finished()->create();

        Livewire::actingAs($assessment->user)->test(Sidebar::class)
            ->assertSee('Aprender IA')
            ->assertDontSee('Descubra o seu nível em IA');
    });

    it('mounts the assessment only when the person opens it', function (): void {
        Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
            ->assertDontSeeLivewire(Show::class)
            ->call('openAssessment')
            ->assertSeeLivewire(Show::class)
            ->call('openAssessment')
            ->assertDispatched('open-ai-assessment');
    });

    it('ends the invitation as soon as the first assessment concludes', function (): void {
        $user = User::factory()->create();
        $component = Livewire::actingAs($user)->test(Sidebar::class)->assertSee('Descubra o seu nível em IA');
        AiAssessment::factory()->for($user)->finished()->create();

        $component->dispatch('ai-assessment-rewarded')->assertDontSee('Descubra o seu nível em IA');
    });

    it('keeps inviting after an assessment that ended without a level', function (): void {
        $ended = AiAssessment::factory()->create(['finished_at' => now()]);

        Livewire::actingAs($ended->user)->test(Sidebar::class)->assertSee('Descubra o seu nível em IA');
    });

    it('closes the invitation for good', function (): void {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Sidebar::class)
            ->call('dismissAiCallout')
            ->assertDontSee('Descubra o seu nível em IA');

        Livewire::actingAs($user->refresh())->test(Sidebar::class)->assertDontSee('Descubra o seu nível em IA');
    });

    it('hides the assessment without the YouTube key', function (): void {
        config()->set('services.youtube.key', null);

        Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
            ->assertDontSee('Aprender IA')
            ->assertDontSee('Descubra o seu nível em IA');
    });
});

it('lets the person pick the theme in the user menu: light, dark or the system one', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Sidebar::class)
        ->assertSeeHtml('x-model="$flux.appearance"')
        ->assertSeeInOrder(['Tema', 'Claro', 'Escuro', 'Sistema', 'Sair']);
});

it('drops a project deleted on the open page', function (): void {
    $project = Project::factory()->create(['name' => 'Trocas']);
    $sidebar = Livewire::actingAs($project->owner)->test(Sidebar::class)->assertSee('Trocas');

    $project->delete();

    $sidebar->dispatch('project::changed')->assertDontSee('Trocas');
});
