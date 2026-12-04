<?php

declare(strict_types=1);

namespace App\Ai\Tools\Concerns;

use App\Exceptions\Agent\ToolFailed;
use App\Exceptions\Workspace\WorkspaceException;
use Laravel\Ai\Tools\Request;

/**
 * The one place a failed tool call becomes its answer: "Error: <what went wrong>". The agent reads
 * the prefix as a failure to correct. A tool does its work in run() and throws ToolFailed, or lets a
 * WorkspaceException (a bad path, a file too large) through.
 */
trait MapsToolErrors
{
    public function handle(Request $request): string
    {
        try {
            return $this->run($request);
        } catch (ToolFailed|WorkspaceException $exception) {
            return 'Error: '.$exception->getMessage();
        }
    }

    abstract private function run(Request $request): string;
}
