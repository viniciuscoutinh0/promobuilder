<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Enums\FeedbackReason;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Why a person gave an answer a thumbs down: both fields optional.
 */
final class AnswerFeedbackForm extends Form
{
    public string $reason = '';

    public string $comment = '';

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'reason' => ['nullable', Rule::enum(FeedbackReason::class)],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
