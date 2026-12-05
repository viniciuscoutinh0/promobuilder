<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use Laravel\Ai\Contracts\Tool;

interface AgentTool extends Tool
{
    public const string READING_FILES = 'Analisando os arquivos';

    public function name(): string;

    /**
     * What the chat shows while the call runs, in pt-BR.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function activityLabel(array $arguments): string;
}
