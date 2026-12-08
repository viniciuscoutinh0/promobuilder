<?php

declare(strict_types=1);

namespace App\Http\Requests\Apps;

use App\Data\Emails\AppEmailRequestData;
use App\Models\MailSettings;
use App\Services\Emails\EmailAttachments;
use App\Services\Emails\EmailTemplateCompiler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * POST /_api/emails from the SDK's pb.email.send() (ADR 0012).
 */
final class SendAppEmailRequest extends FormRequest
{
    public const int MAX_RECIPIENTS = 10;

    /** @var list<array{filename: string, contents: string}>|null decoded by after() */
    private ?array $decodedAttachments = null;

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
            'attachments' => ['nullable', 'array', 'max:'.EmailAttachments::MAX_FILES],
            'attachments.*.filename' => ['required', 'string', 'max:255'],
            'attachments.*.content' => ['required', 'string'],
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

                $this->checkAttachments($validator);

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
            attachments: $this->decodedAttachments ?? [],
        );
    }

    /**
     * Decodes the attachments once, checking their size and their content.
     */
    private function checkAttachments(Validator $validator): void
    {
        $files = [];
        $total = 0;
        $attachments = new EmailAttachments;

        foreach ((array) $this->input('attachments', []) as $attachment) {
            $contents = base64_decode((string) $attachment['content'], true);
            if ($contents === false) {
                $validator->errors()->add('attachments', "{$attachment['filename']}: content must be the file in base64.");

                return;
            }

            $total += strlen($contents);
            if ($total > EmailAttachments::MAX_TOTAL_BYTES) {
                $validator->errors()->add('attachments', 'Attachments may have up to '.(EmailAttachments::MAX_TOTAL_BYTES / 1024 / 1024).' MB together.');

                return;
            }

            $refusal = $attachments->refusal((string) $attachment['filename'], $contents);
            if ($refusal !== null) {
                $validator->errors()->add('attachments', $refusal);

                return;
            }

            $files[] = ['filename' => (string) $attachment['filename'], 'contents' => $contents];
        }

        $this->decodedAttachments = $files;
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
