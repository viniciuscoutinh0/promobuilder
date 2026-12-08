<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Actions\Projects\Emails\DisableAppEmails;
use App\Actions\Projects\Emails\EnableAppEmails;
use App\Exceptions\Mail\AppEmailsNotConfigured;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The Mais section where the owner turns the app's emails on and off (ADR 0012).
 */
final class Emails extends Component
{
    use AuthorizesProject;

    public const string ONLY_OWNER = 'Só o dono do projeto liga e desliga os e-mails.';

    #[Locked]
    public Project $project;

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->authorize('view', $project);
    }

    #[Computed]
    public function settings(): MailSettings
    {
        return MailSettings::current();
    }

    #[Computed]
    public function configured(): bool
    {
        return $this->settings->mail_provider_id !== null;
    }

    #[Computed]
    public function canManage(): bool
    {
        /** @var User $user */
        $user = Auth::user();

        return $user->can('manageEmails', $this->project);
    }

    public function enable(EnableAppEmails $enable): void
    {
        if (! $this->allowed('manageEmails', self::ONLY_OWNER)) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();

        try {
            $enable->handle($this->project, $user);
        } catch (AppEmailsNotConfigured) {
            unset($this->settings, $this->configured);
            Flux::toast('O e-mail dos apps ainda não foi configurado pela administração.', variant: 'warning');

            return;
        }

        Flux::toast('E-mails ligados. Peça ao agente o e-mail que o app deve enviar.', variant: 'success');
    }

    public function disable(DisableAppEmails $disable): void
    {
        if (! $this->allowed('manageEmails', self::ONLY_OWNER)) {
            return;
        }

        $disable->handle($this->project);
        Flux::toast('E-mails desligados. O app não envia mais nada.');
    }

    public function render(): View
    {
        return view('livewire.projects.emails');
    }
}
