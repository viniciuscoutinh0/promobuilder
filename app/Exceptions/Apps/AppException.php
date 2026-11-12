<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Failures of the generated apps' gateway (/_api/*). Rendered as {"error": {"code", "message"}}
 * so the SDK and the agent get a stable shape.
 */
abstract class AppException extends RuntimeException
{
    abstract public function status(): int;

    abstract public function errorCode(): string;

    public function render(): JsonResponse
    {
        return response()->json(['error' => ['code' => $this->errorCode(), 'message' => $this->getMessage()]], $this->status());
    }
}
