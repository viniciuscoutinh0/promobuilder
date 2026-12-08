<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\Emails\AppEmailRequestData;
use App\Models\MailSettings;
use App\Services\Emails\EmailTemplateCompiler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /_api/emails from the SDK's pb.email.send() (ADR 0012).
 */
final class SendAppEmailRequest extends FormRequest
{
    public const int MAX_RECIPIENTS = 10;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'template' => ['required', 'string', 'max:100', 'regex:'.EmailTemplateCompiler::NAME_PATTERN],
            'to' => ['required', 'array', 'min:1'],
            'cc' => ['nullable', 'array'],
            'bcc' => ['nullable', 'array'],
            'to.*' => ['string', 'email:strict', 'max:255'],
            'cc.*' => ['string', 'email:strict', 'max:255'],
            'bcc.*' => ['string', 'email:strict', 'max:255'],
            'replyTo' => ['nullable', 'string', 'email:strict', 'max:255'],
            'vars' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $recipients = [...$this->list('to'), ...$this->list('cc'), ...$this->list('bcc')];
                if (count($recipients) > self::MAX_RECIPIENTS) {
                    $validator->errors()->add('to', 'Up to '.self::MAX_RECIPIENTS.' recipients per email, to, cc and bcc together.');
                }

                $settings = MailSettings::current();
                $refused = array_values(array_filter([...$recipients, $this->input('replyTo')], fn (mixed $email): bool => is_string($email) && ! $settings->allows($email)));
                if ($refused !== []) {
                    $validator->errors()->add('to', 'The app may only send to '.implode(', ', $settings->allowedDomains()).'; refused: '.implode(', ', $refused).'.');
                }
            },
        ];
    }

    public function toData(): AppEmailRequestData
    {
        /** @var array<string, mixed> $vars */
        $vars = $this->validated('vars') ?? [];

        return new AppEmailRequestData(
            template: (string) $this->validated('template'),
            to: $this->list('to'),
            cc: $this->list('cc'),
            bcc: $this->list('bcc'),
            replyTo: $this->validated('replyTo') === null ? null : mb_strtolower((string) $this->validated('replyTo')),
            vars: $vars,
        );
    }

    /**
     * A recipient list lowercase and each once; the SDK also accepts one address as a string.
     *
     * @return list<string>
     */
    private function list(string $key): array
    {
        $value = $this->input($key) ?? [];

        return array_values(array_unique(array_map(fn (mixed $email): string => mb_strtolower(trim((string) $email)), is_array($value) ? $value : [$value])));
    }

    protected function prepareForValidation(): void
    {
        foreach (['to', 'cc', 'bcc'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => [$this->input($key)]]);
            }
        }
    }
}
