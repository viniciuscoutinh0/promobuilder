<?php

declare(strict_types=1);

namespace App\Services\Emails;

use App\Data\Emails\EmailTemplateData;
use App\Enums\EmailVariableType;
use App\Exceptions\Emails\InvalidEmailTemplate;
use App\Services\Builder\BuilderContract;
use Dom\Element;
use Dom\HTMLDocument;
use JsonException;

/**
 * Turns the emails folder of a build into the templates frozen in its version: every pair
 * checked, every variable declared, the HTML stripped of what could run or post (ADR 0012).
 */
final readonly class EmailTemplateCompiler
{
    public const string NAME_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const int MAX_NAME_LENGTH = 100;

    private const string VARIABLE_NAME = '[A-Za-z_][A-Za-z0-9_]*';

    public const string PLACEHOLDER_PATTERN = '/\{\{\s*('.self::VARIABLE_NAME.')\s*\}\}/';

    private const int MAX_SUBJECT_LENGTH = 200;

    /** Elements that run code, load other pages or collect input. */
    private const array REMOVED_ELEMENTS = ['script', 'noscript', 'form', 'input', 'button', 'select', 'textarea', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'base', 'meta', 'link', 'template'];

    private const array URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'background', 'poster', 'xlink:href'];

    /**
     * @param  array<string, string>  $files  file name (.html or .json) => contents
     * @return array<string, EmailTemplateData> by template name
     *
     * @throws InvalidEmailTemplate
     */
    public function compile(array $files): array
    {
        $dir = BuilderContract::emailsDirectory();
        $names = [];

        foreach (array_keys($files) as $file) {
            $name = (string) preg_replace('/\.(html|json)$/', '', $file);
            if (preg_match(self::NAME_PATTERN, $name) !== 1 || strlen($name) > self::MAX_NAME_LENGTH) {
                throw InvalidEmailTemplate::in("{$dir}/{$file}", 'the template name must be kebab-case (lowercase letters, digits and -), up to '.self::MAX_NAME_LENGTH.' characters, like order-confirmed.');
            }
            $names[$name] = true;
        }

        $templates = [];
        foreach (array_keys($names) as $name) {
            if (! isset($files["{$name}.html"], $files["{$name}.json"])) {
                $missing = isset($files["{$name}.html"]) ? "{$name}.json" : "{$name}.html";
                throw InvalidEmailTemplate::in("{$dir}/{$missing}", 'missing: every template is a pair of .html and .json files with the same name.');
            }

            $templates[$name] = $this->template($name, $files["{$name}.html"], $files["{$name}.json"]);
        }

        ksort($templates);

        return $templates;
    }

    private function template(string $name, string $html, string $json): EmailTemplateData
    {
        $dir = BuilderContract::emailsDirectory();
        [$subject, $variables] = $this->definition("{$dir}/{$name}.json", $json);

        if (trim($html) === '') {
            throw InvalidEmailTemplate::in("{$dir}/{$name}.html", 'the template is empty.');
        }

        foreach (['subject' => [$subject, "{$name}.json"], 'html' => [$html, "{$name}.html"]] as [$text, $file]) {
            $this->checkPlaceholders("{$dir}/{$file}", $text, $variables);
        }

        return new EmailTemplateData($name, $subject, $variables, $this->sanitize("{$dir}/{$name}.html", $html, $variables));
    }

    /**
     * @return array{0: string, 1: array<string, EmailVariableType>}
     */
    private function definition(string $file, string $json): array
    {
        try {
            $definition = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidEmailTemplate::in($file, "invalid JSON ({$exception->getMessage()}).");
        }

        if (! is_array($definition) || array_is_list($definition)) {
            throw InvalidEmailTemplate::in($file, 'must be an object like {"subject": "...", "variables": {"name": "string"}}.');
        }

        $subject = $definition['subject'] ?? null;
        if (! is_string($subject) || trim($subject) === '' || mb_strlen($subject) > self::MAX_SUBJECT_LENGTH || preg_match('/[\r\n]/', $subject) === 1) {
            throw InvalidEmailTemplate::in($file, 'subject must be one line of text, up to '.self::MAX_SUBJECT_LENGTH.' characters.');
        }

        $declared = $definition['variables'] ?? [];
        if (! is_array($declared) || ($declared !== [] && array_is_list($declared))) {
            throw InvalidEmailTemplate::in($file, 'variables must be an object of name => type ('.self::typeNames().').');
        }

        $variables = [];
        foreach ($declared as $variable => $type) {
            if (preg_match('/^'.self::VARIABLE_NAME.'$/', (string) $variable) !== 1) {
                throw InvalidEmailTemplate::in($file, "variable \"{$variable}\" must use letters, digits and _ only, not starting with a digit.");
            }
            $variables[(string) $variable] = EmailVariableType::tryFrom(is_string($type) ? $type : '')
                ?? throw InvalidEmailTemplate::in($file, "variable \"{$variable}\" has an unknown type; use ".self::typeNames().'.');
        }

        return [$subject, $variables];
    }

    /**
     * @param  array<string, EmailVariableType>  $variables
     */
    private function checkPlaceholders(string $file, string $text, array $variables): void
    {
        preg_match_all('/\{\{(.*?)\}\}/s', $text, $all);
        foreach ($all[0] as $placeholder) {
            if (preg_match(self::PLACEHOLDER_PATTERN, $placeholder, $match) !== 1) {
                throw InvalidEmailTemplate::in($file, "{$placeholder} is not a variable; write {{name}} with letters, digits and _ only. Templates have no logic: no if, loops or dots.");
            }
            if (! isset($variables[$match[1]])) {
                throw InvalidEmailTemplate::in($file, "{{{$match[1]}}} is not declared in the variables of the .json file.");
            }
        }
    }

    /**
     * @param  array<string, EmailVariableType>  $variables
     */
    private function sanitize(string $file, string $html, array $variables): string
    {
        // Placeholders become plain tokens while the HTML is parsed: the serializer would escape
        // the braces inside an address.
        $tokens = [];
        $html = (string) preg_replace_callback(self::PLACEHOLDER_PATTERN, function (array $match) use (&$tokens): string {
            $token = 'pbvar'.count($tokens).'x'.bin2hex(random_bytes(4));
            $tokens[$token] = $match[1];

            return $token;
        }, $html);

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>'.$html.'</body></html>', LIBXML_NOERROR);
        $body = $document->body;
        if ($body === null) {
            throw InvalidEmailTemplate::in($file, 'could not be read as HTML.');
        }

        foreach (self::REMOVED_ELEMENTS as $tag) {
            foreach (iterator_to_array($body->getElementsByTagName($tag)) as $element) {
                $element->remove();
            }
        }

        foreach (iterator_to_array($body->getElementsByTagName('*')) as $element) {
            $this->cleanAttributes($file, $element, $tokens, $variables);
        }

        return strtr($body->innerHTML, array_map(fn (string $name): string => "{{{$name}}}", $tokens));
    }

    /**
     * @param  array<string, string>  $tokens
     * @param  array<string, EmailVariableType>  $variables
     */
    private function cleanAttributes(string $file, Element $element, array $tokens, array $variables): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = mb_strtolower($attribute->name);
            $value = $attribute->value;

            if (str_starts_with($name, 'on') || ($name === 'style' && preg_match('/expression\s*\(|javascript:|url\s*\(/i', $value) === 1)) {
                $element->removeAttribute($attribute->name);

                continue;
            }

            if (! in_array($name, self::URL_ATTRIBUTES, true)) {
                continue;
            }

            if (preg_match('/^\s*(javascript|vbscript|data(?!:image\/(png|gif|jpe?g|webp);))/i', $value) === 1) {
                $element->removeAttribute($attribute->name);

                continue;
            }

            foreach ($tokens as $token => $variable) {
                if (str_contains($value, $token) && $variables[$variable] !== EmailVariableType::Url) {
                    throw InvalidEmailTemplate::in($file, "{{{$variable}}} is used in {$name}=\"...\", so it must be declared as \"url\".");
                }
            }
        }
    }

    private static function typeNames(): string
    {
        return implode(', ', array_map(fn (EmailVariableType $type): string => "\"{$type->value}\"", EmailVariableType::cases()));
    }
}
