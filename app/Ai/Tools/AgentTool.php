<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use Laravel\Ai\Contracts\Tool;

/**
 * A tool of the coding agent. It owns its name (the NAME constant, which the agent's instructions
 * and the other tools read), the line the chat shows while it runs, and, through MapsToolErrors,
 * how its failures reach the agent.
 */
interface AgentTool extends Tool
{
    /**
     * The line of a tool that only reads, and of a call the chat does not know.
     */
    public const string READING_FILES = 'Analisando os arquivos';

    public function name(): string;

    /**
     * What the chat shows while the call runs, in pt-BR.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function activityLabel(array $arguments): string;
}
