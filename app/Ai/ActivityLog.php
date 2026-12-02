<?php

declare(strict_types=1);

namespace App\Ai;

use App\Enums\ActivityEntryType;

/**
 * What the agent did while answering, in order: thoughts (reasoning summaries, when the provider
 * sends them), text and tool calls with their outcome. Shown as "N ações executadas" in the chat.
 */
final class ActivityLog
{
    /**
     * @var list<array{type: 'thought'|'text', text: string}|array{type: 'tool', name: string, label: string, ok: ?bool}>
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

    public function toolCall(string $id, string $name, string $label): void
    {
        $this->trimLast();
        $this->entries[] = ['type' => ActivityEntryType::Tool->value, 'name' => $name, 'label' => $label, 'ok' => null];
        $this->calls[$id] = array_key_last($this->entries);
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
     * The tool calls among stored entries (messages.activity).
     *
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    public static function tools(array $entries): array
    {
        return array_values(array_filter($entries, fn (array $entry): bool => $entry['type'] === ActivityEntryType::Tool->value));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(): array
    {
        $this->trimLast();

        return array_values($this->entries);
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

    /**
     * A text or thought entry ends when something else starts: trim it, and drop it when blank.
     */
    private function trimLast(): void
    {
        $last = array_key_last($this->entries);

        if ($last === null || $this->entries[$last]['type'] === ActivityEntryType::Tool->value) {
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
