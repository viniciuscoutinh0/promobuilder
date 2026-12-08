<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Models\MailSettings;
use Livewire\Form;

final class MailSettingsForm extends Form
{
    /** Comma or line separated, as typed. */
    public string $extra_domains = '';

    public string $daily_limit = '500';

    public string $per_minute_limit = '10';

    public function fillFrom(MailSettings $settings): void
    {
        $this->extra_domains = implode(', ', $settings->extra_domains);
        $this->daily_limit = (string) $settings->daily_limit;
        $this->per_minute_limit = (string) $settings->per_minute_limit;
    }

    /**
     * @return list<string>
     */
    public function domains(): array
    {
        return array_values(array_filter(array_map(
            fn (string $domain): string => mb_strtolower(trim($domain)),
            preg_split('/[\s,;]+/', $this->extra_domains) ?: [],
        )));
    }

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'extra_domains' => [function (string $attribute, mixed $value, callable $fail): void {
                foreach ($this->domains() as $domain) {
                    if (preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/', $domain) !== 1) {
                        $fail("\"{$domain}\" não é um domínio, como fornecedor.com.br.");

                        return;
                    }
                }
            }],
            'daily_limit' => ['required', 'integer', 'between:1,100000'],
            'per_minute_limit' => ['required', 'integer', 'between:1,1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['daily_limit' => 'limite por dia', 'per_minute_limit' => 'limite por minuto'];
    }
}
