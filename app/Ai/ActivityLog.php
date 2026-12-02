<?php

declare(strict_types=1);

namespace App\Ai;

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
        $this->append('thought', $delta);
    }

    public function text(string $delta): void
    {
        $this->append('text', $delta);
    }

    public function toolCall(string $id, string $name, string $label): void
    {
        $this->trimLast();
        $this->entries[] = ['type' => 'tool', 'name' => $name, 'label' => $label, 'ok' => null];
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
        return count(array_filter($this->entries, fn (array $entry): bool => $entry['type'] === 'tool'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(): array
    {
        $this->trimLast();

        return array_values($this->entries);
    }

    private function append(string $type, string $delta): void
    {
        $last = array_key_last($this->entries);

        if ($last !== null && $this->entries[$last]['type'] === $type) {
            $this->entries[$last]['text'] .= $delta;

            return;
        }

        $this->trimLast();
        $this->entries[] = ['type' => $type, 'text' => $delta];
    }

    /**
     * A text or thought entry ends when something else starts: trim it, and drop it when blank.
     */
    private function trimLast(): void
    {
        $last = array_key_last($this->entries);

        if ($last === null || $this->entries[$last]['type'] === 'tool') {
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
