<?php

declare(strict_types=1);

namespace App\Ai\Interview;

use App\Data\Chat\AnswerData;
use App\Data\Chat\QuestionData;
use App\Data\Chat\QuestionOptionData;

/**
 * Plain text of an interview round for the agent's history, which keeps text only (ADR 0005).
 */
final class RoundText
{
    /**
     * @param  list<QuestionData>  $questions
     */
    public static function questions(array $questions): string
    {
        $lines = ['Perguntas enviadas:'];
        foreach ($questions as $index => $question) {
            $options = implode('; ', array_map(fn (QuestionOptionData $option): string => $option->label.($option->recommended ? ' (recomendada)' : ''), $question->options));
            $lines[] = ($index + 1).'. '.$question->title.' ['.$question->type->label()."] Opções: {$options}";
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<QuestionData>  $questions
     * @param  array<string, AnswerData>  $answers  By question id.
     */
    public static function answers(array $questions, array $answers): string
    {
        $lines = ['Respostas:'];
        foreach ($questions as $question) {
            $answer = $answers[$question->id] ?? new AnswerData([]);
            $chosen = $question->chosenLabels($answer);
            if ($answer->other !== null) {
                $chosen[] = 'Outro: '.$answer->other;
            }
            $lines[] = '- '.$question->title.' → '.($chosen === [] ? 'sem resposta' : implode('; ', $chosen));
        }

        return implode("\n", $lines);
    }
}
