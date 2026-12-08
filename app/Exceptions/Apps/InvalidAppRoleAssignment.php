<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use App\Enums\AppRoleRefusal;
use Illuminate\Http\JsonResponse;

final class InvalidAppRoleAssignment extends AppException
{
    private function __construct(public readonly AppRoleRefusal $refusal)
    {
        parent::__construct($refusal->message());
    }

    public static function because(AppRoleRefusal $refusal): self
    {
        return new self($refusal);
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'invalid';
    }

    /**
     * Same shape as the gateway's validation errors, with the field it is about.
     */
    public function render(): JsonResponse
    {
        return response()->json(['error' => [
            'code' => $this->errorCode(),
            'message' => $this->getMessage(),
            'fields' => [$this->refusal->field() => [$this->getMessage()]],
        ]], $this->status());
    }
}
