<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apps;

use App\Actions\Apps\Emails\SendAppEmail;
use App\Data\Apps\AppContextData;
use App\Enums\EmailSendStatus;
use App\Exceptions\Apps\AppEmailNotFound;
use App\Exceptions\Emails\InvalidEmailVariables;
use App\Http\Requests\Apps\SendAppEmailRequest;
use App\Models\EmailSend;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

    public function status(Request $request): JsonResponse
    {
        /** @var AppContextData $context */
        $context = $request->attributes->get(AppContextData::class);
        // By name: the host's {publicId} or {slug} comes first among the route parameters.
        $email = (string) $request->route('email');

        $send = EmailSend::query()->where('project_id', $context->project->id)->find($email, ['id', 'status', 'sent_at'])
            ?? throw AppEmailNotFound::send($email);

        // The SDK knows no "sending" (ADR 0012): to the app it is still on its way.
        $status = $send->status === EmailSendStatus::Sending ? EmailSendStatus::Queued : $send->status;

        return response()->json(['id' => $send->id, 'status' => $status->value, 'sentAt' => $send->sent_at?->toIso8601String()]);
    }
}
