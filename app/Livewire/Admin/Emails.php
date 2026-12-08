<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Actions\Admin\Mail\DeleteMailProvider;
use App\Actions\Admin\Mail\SaveMailProvider;
use App\Actions\Admin\Mail\SaveMailSettings;
use App\Actions\Admin\Mail\TestMailProvider;
use App\Actions\Admin\Mail\UseMailProvider;
use App\Enums\EmailSendStatus;
use App\Enums\MailDriver;
use App\Exceptions\Mail\MailProviderFailed;
use App\Exceptions\Mail\MailProviderInUse;
use App\Exceptions\Mail\MailProviderNotTested;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Forms\MailProviderForm;
use App\Livewire\Forms\MailSettingsForm;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\User;
use App\Queries\Emails\EmailSendsQuery;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Providers the apps' emails go out through, the one in use, and the rules every app follows (ADR 0012).
 */
#[Title('E-mail dos apps')]
final class Emails extends Component
{
    use AuthorizesAdmin;
    use WithPagination;

    public MailProviderForm $providerForm;

    public MailSettingsForm $settingsForm;

    /** EmailSendStatus value, or '' for every status. */
    public string $status = '';

    /** Project id, or '' for every project. */
    public string $project = '';

    public function mount(): void
    {
        $this->settingsForm->fillFrom($this->settings);
    }

    /**
     * @return Collection<int, MailProvider>
     */
    #[Computed]
    public function providers(): Collection
    {
        return MailProvider::query()->orderBy('name')->get();
    }

    #[Computed]
    public function settings(): MailSettings
    {
        return MailSettings::current();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function companyDomains(): array
    {
        return config('promobuilder.invite_domains');
    }

    public function updatedStatus(): void
    {
        $this->resetPage('envios');
    }

    public function updatedProject(): void
    {
        $this->resetPage('envios');
    }

    /**
     * Projects that sent something, to filter the log by.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function sendingProjects(): Collection
    {
        return Project::query()
            ->whereIn('id', EmailSend::query()->select('project_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return LengthAwarePaginator<int, EmailSend>
     */
    #[Computed]
    public function sends(): LengthAwarePaginator
    {
        $projectId = ctype_digit($this->project) ? (int) $this->project : null;

        return app(EmailSendsQuery::class)->handle($projectId, EmailSendStatus::tryFrom($this->status), 20, 'envios');
    }

    public function createProvider(): void
    {
        $this->providerForm->reset();
        $this->resetValidation();
        Flux::modal('mail-provider-form')->show();
    }

    public function editProvider(int $id): void
    {
        $this->resetValidation();
        $this->providerForm->fillFrom(MailProvider::query()->findOrFail($id));
        Flux::modal('mail-provider-form')->show();
    }

    public function saveProvider(SaveMailProvider $save): void
    {
        $provider = $this->providerForm->providerId === null ? null : MailProvider::query()->findOrFail($this->providerForm->providerId);

        try {
            $data = $this->providerForm->toData();
        } finally {
            // Not echoed back in the component snapshot: a failed save asks for it again.
            $this->providerForm->secret = '';
        }

        try {
            $save->handle($provider, $data, $this->admin());
        } catch (MailProviderFailed $exception) {
            report($exception);
            Flux::toast('Este provedor está em uso e não enviou o teste com essa mudança, que não foi salva. Veja o log para os detalhes.', heading: $data->name, variant: 'danger');

            return;
        }

        $this->providerForm->reset();
        unset($this->providers, $this->settings);
        Flux::modal('mail-provider-form')->close();
        Flux::toast('Provedor salvo. Envie um teste antes de colocar em uso.');
    }

    public function testProvider(int $id, TestMailProvider $test): void
    {
        $provider = MailProvider::query()->findOrFail($id);

        try {
            $test->handle($provider, $this->admin());
        } catch (MailProviderFailed $exception) {
            report($exception);
            Flux::toast('O teste não foi enviado. Veja o log para os detalhes.', heading: $provider->name, variant: 'danger');

            return;
        }

        unset($this->providers);
        Flux::toast("Teste enviado para {$this->admin()->email}.", heading: $provider->name, variant: 'success');
    }

    public function useProvider(?int $id, UseMailProvider $use): void
    {
        $provider = $id === null ? null : MailProvider::query()->findOrFail($id);

        try {
            $use->handle($provider, $this->admin());
        } catch (MailProviderNotTested) {
            Flux::toast('Envie um teste antes de colocar este provedor em uso.', heading: $provider?->name, variant: 'warning');

            return;
        }

        unset($this->settings);
        Flux::toast($provider === null ? 'Os apps não enviam mais e-mails até outro provedor entrar em uso.' : 'Provedor em uso pelos apps.', heading: $provider?->name);
    }

    public function deleteProvider(int $id, DeleteMailProvider $delete): void
    {
        $provider = MailProvider::query()->findOrFail($id);

        try {
            $delete->handle($provider);
        } catch (MailProviderInUse) {
            Flux::toast('Este provedor está em uso. Tire de uso antes de excluir.', heading: $provider->name, variant: 'warning');

            return;
        }

        unset($this->providers);
        Flux::toast('Provedor excluído.');
    }

    public function saveSettings(SaveMailSettings $save): void
    {
        $data = $this->settingsForm->validate();

        $settings = $save->handle($this->settingsForm->domains(), (int) $data['daily_limit'], (int) $data['per_minute_limit'], $this->admin());

        $this->settingsForm->fillFrom($settings);
        unset($this->settings);
        Flux::toast('Regras salvas.');
    }

    public function render(): View
    {
        return view('livewire.admin.emails', ['drivers' => MailDriver::cases(), 'statuses' => EmailSendStatus::cases()]);
    }

    private function admin(): User
    {
        /** @var User */
        return Auth::user();
    }
}
