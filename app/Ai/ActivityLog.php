<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enums\ActivityEntryType;
use Laravel\Ai\Responses\Data\TextUsage;

/**
 * What the agent did while answering, in order: thoughts (reasoning summaries, when the provider
 * sends them), text, tool calls with their arguments and outcome, and the end of each model call
 * with its tokens. Shown as "N ações executadas" in the chat, and in full on the admin's analysis.
 */
final class ActivityLog
{
    /** Longest stored arguments of a tool call: a written file's content is not worth keeping whole. */
    public const int ARGUMENTS_LIMIT = 2000;

    /**
     * @var list<array{type: 'thought'|'text', text: string}|array{type: 'tool', name: string, label: string, ok: ?bool, arguments?: string}|array{type: 'step', input: int, output: int, cache_read: ?int, cache_write: ?int, reasoning: ?int}>
     */
    private array $entries = [];

    /**
     * @var array<string, int> entry index of each tool call id
     */
    private array $calls = [];

    public function thought(string $delta): void
    {
        $this->append(ActivityEntryType::Thought, $delta);
    }

    public function text(string $delta): void
    {
        $this->append(ActivityEntryType::Text, $delta);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function toolCall(string $id, string $name, string $label, array $arguments = []): void
    {
        $this->trimLast();
        $this->entries[] = ['type' => ActivityEntryType::Tool->value, 'name' => $name, 'label' => $label, 'ok' => null, 'arguments' => self::clip($arguments)];
        $this->calls[$id] = array_key_last($this->entries);
    }

    public function step(TextUsage $usage): void
    {
        $this->trimLast();
        $this->entries[] = [
            'type' => ActivityEntryType::Step->value,
            'input' => $usage->inputTokens,
            'output' => $usage->outputTokens,
            'cache_read' => $usage->cacheReadInputTokens,
            'cache_write' => $usage->cacheWriteInputTokens,
            'reasoning' => $usage->reasoningTokens,
        ];
    }

    public function toolResult(string $id, bool $successful): void
    {
        if (isset($this->calls[$id])) {
            $this->entries[$this->calls[$id]]['ok'] = $successful;
        }
    }

    public function toolCount(): int
    {
        return count(self::tools($this->entries));
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    public static function tools(array $entries): array
    {
        return array_values(array_filter($entries, fn (array $entry): bool => $entry['type'] === ActivityEntryType::Tool->value));
    }

    /**
     * Calls per tool, most used first.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return list<array{name: string, calls: int, failed: int}>
     */
    public static function toolCounts(array $entries): array
    {
        $counts = [];

        foreach (self::tools($entries) as $tool) {
            $counts[$tool['name']] ??= ['name' => $tool['name'], 'calls' => 0, 'failed' => 0];
            $counts[$tool['name']]['calls']++;
            $counts[$tool['name']]['failed'] += $tool['ok'] === false ? 1 : 0;
        }

        usort($counts, fn (array $a, array $b): int => $b['calls'] <=> $a['calls']);

        return $counts;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(): array
    {
        $this->trimLast();

        return array_values($this->entries);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function clip(array $arguments): string
    {
        $json = $arguments === [] ? '{}' : (string) json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return mb_strlen($json) > self::ARGUMENTS_LIMIT ? mb_substr($json, 0, self::ARGUMENTS_LIMIT).'…' : $json;
    }

    private function append(ActivityEntryType $type, string $delta): void
    {
        $last = array_key_last($this->entries);

        if ($last !== null && $this->entries[$last]['type'] === $type->value) {
            $this->entries[$last]['text'] .= $delta;

            return;
        }

        $this->trimLast();
        $this->entries[] = ['type' => $type->value, 'text' => $delta];
    }

    private function trimLast(): void
    {
        $last = array_key_last($this->entries);

        if ($last === null || ! in_array($this->entries[$last]['type'], [ActivityEntryType::Text->value, ActivityEntryType::Thought->value], true)) {
            return;
        }

        $text = trim($this->entries[$last]['text']);

        if ($text === '') {
            array_pop($this->entries);
            $this->entries = array_values($this->entries);

            return;
        }

        $this->entries[$last]['text'] = $text;
    }
}
