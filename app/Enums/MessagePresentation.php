<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How the chat shows a message (ConversationData::presentation).
 */
enum MessagePresentation
{
    /** The platform's request to fix a failed build: one muted line. */
    case Autofix;

    /** A person's answers to a round: the questions over chips of the chosen options. */
    case SentAnswers;

    /** Anything else a person sent: a bubble, with its files and skills. */
    case Request;

    /** An answer the person stopped: its text so far and a seal. */
    case Cancelled;

    case Failed;

    /** An answer being queued or generated: streamed text and the thinking line. */
    case Running;

    /** A round of questions: the questionnaire. */
    case Questions;

    /** A finished planning answer: the spec card. */
    case SpecDraft;

    /** A finished answer: activity, markdown and actions. */
    case Answer;
}
