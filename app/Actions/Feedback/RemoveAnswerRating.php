<?php

declare(strict_types=1);

namespace App\Actions\Feedback;

use App\Models\Message;
use App\Models\User;

final readonly class RemoveAnswerRating
{
    public function handle(Message $answer, User $user): void
    {
        $answer->feedback()->where('user_id', $user->id)->delete();
    }
}
