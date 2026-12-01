<?php

declare(strict_types=1);

namespace App\Ai\Interview;

/**
 * Plain text of an interview round for the agent's history, which keeps text only (ADR 0005).
 */
final class RoundText
{
    /**
     * @param  list<array{id: string, title: string, type: string, options: list<array{id: string, label: string, description: string, recommended: bool}>}>  $questions
     */
    public static function questions(array $questions): string
    {
        $lines = ['Perguntas enviadas:'];
        foreach ($questions as $index => $question) {
            $options = implode('; ', array_map(fn (array $option): string => $option['label'].($option['recommended'] ? ' (recomendada)' : ''), $question['options']));
            $lines[] = ($index + 1).'. '.$question['title'].' ['.($question['type'] === 'multiple' ? 'várias respostas' : 'uma resposta')."] Opções: {$options}";
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<array{id: string, title: string, type: string, options: list<array{id: string, label: string, description: string, recommended: bool}>}>  $questions
     * @param  array<string, array{options: list<string>, other: string|null}>  $answers  By question id.
     */
    public static function answers(array $questions, array $answers): string
    {
        $lines = ['Respostas:'];
        foreach ($questions as $question) {
            $answer = $answers[$question['id']] ?? ['options' => [], 'other' => null];
            $chosen = array_values(array_map(
                fn (array $option): string => $option['label'],
                array_filter($question['options'], fn (array $option): bool => in_array($option['id'], $answer['options'], true)),
            ));
            if (($answer['other'] ?? null) !== null && trim($answer['other']) !== '') {
                $chosen[] = 'Outro: '.trim($answer['other']);
            }
            $lines[] = '- '.$question['title'].' → '.($chosen === [] ? 'sem resposta' : implode('; ', $chosen));
        }

        return implode("\n", $lines);
    }
}
