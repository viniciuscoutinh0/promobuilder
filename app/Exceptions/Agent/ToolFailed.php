<?php

declare(strict_types=1);

namespace App\Exceptions\Agent;

/**
 * A tool call the agent cannot have: the message goes back to the agent as the tool's answer
 * (MapsToolErrors), so it says what to do instead.
 */
final class ToolFailed extends AgentException
{
    public static function because(string $message): self
    {
        return new self($message);
    }

    public static function notUploaded(string $name): self
    {
        return new self("{$name} is not among the uploaded files (it was removed, or never uploaded). Check the list of uploaded files.");
    }
}
