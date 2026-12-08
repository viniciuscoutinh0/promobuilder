<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Apps\Emails\SendAppEmail;
use App\Data\Apps\AppContextData;
use App\Exceptions\Emails\InvalidEmailVariables;
use App\Http\Requests\Apps\SendAppEmailRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class AppEmailController
{
    public function send(SendAppEmailRequest $request, SendAppEmail $send): JsonResponse
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);

        try {
            $email = $send->handle($context, $request->toData());
        } catch (InvalidEmailVariables $exception) {
            throw ValidationException::withMessages(['vars' => $exception->getMessage()]);
        }

        return response()->json(['id' => $email->id, 'status' => $email->status->value], 202);
    }
}
