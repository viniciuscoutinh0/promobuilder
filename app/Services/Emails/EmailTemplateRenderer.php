<?php

declare(strict_types=1);

namespace App\Services\Emails;

use App\Data\Emails\EmailTemplateData;
use App\Data\Emails\RenderedEmailData;
use App\Exceptions\Emails\InvalidEmailVariables;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Fills a frozen template with an app's variables, every value escaped, inside the platform's
 * layout (ADR 0012).
 */
final readonly class EmailTemplateRenderer
{
    /**
     * @param  array<string, mixed>  $values
     * @param  string|null  $notice  a note above the content, written by the platform (the preview's)
     *
     * @throws InvalidEmailVariables
     */
    public function render(EmailTemplateData $template, array $values, string $appName, ?string $notice = null): RenderedEmailData
    {
        $this->check($template, $values);

        $strings = array_map(fn (mixed $value): string => is_string($value) ? $value : (string) Number::format($value, maxPrecision: 6, locale: 'pt_BR'), $values);

        $content = $this->fill($template->html, array_map(fn (string $value): string => e($value), $strings));
        $subject = Str::limit(trim((string) preg_replace('/\s+/', ' ', $this->fill($template->subject, $strings))), 250, '…');

        $html = view('mail.apps.layout', ['appName' => $appName, 'content' => $content, 'notice' => $notice])->render();
        $text = $this->plain($content, $appName);

        return new RenderedEmailData($subject, $html, $notice === null ? $text : "{$notice}\n\n{$text}");
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function check(EmailTemplateData $template, array $values): void
    {
        $missing = array_values(array_diff(array_keys($template->variables), array_map(strval(...), array_keys($values))));
        if ($missing !== []) {
            throw InvalidEmailVariables::missing($template->name, $missing);
        }

        $unknown = array_values(array_diff(array_map(strval(...), array_keys($values)), array_keys($template->variables)));
        if ($unknown !== []) {
            throw InvalidEmailVariables::unknown($template->name, $unknown);
        }

        foreach ($template->variables as $name => $type) {
            if (! $type->accepts($values[$name])) {
                throw InvalidEmailVariables::wrongType($template->name, $name, $type->value);
            }
        }
    }

    /**
     * @param  array<string, string>  $values
     */
    private function fill(string $text, array $values): string
    {
        return (string) preg_replace_callback(EmailTemplateCompiler::PLACEHOLDER_PATTERN, fn (array $match): string => $values[$match[1]] ?? '', $text);
    }

    private function plain(string $content, string $appName): string
    {
        $text = (string) preg_replace(['/<(br|\/p|\/div|\/h[1-6]|\/li|\/tr)\b[^>]*>/i', '/<a\b[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/is'], ["\n", '$2 ($1)'], $content);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);
        $text = trim((string) preg_replace(["/[ \t]+/", "/\n\s*\n+/"], [' ', "\n\n"], $text));

        return "{$text}\n\n—\nEnviado pelo app {$appName} via PromoBuilder.";
    }
}
