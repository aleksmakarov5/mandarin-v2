<?php
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;


Broadcast::channel(
    'case-chat.users.{userId}',
    function (User $user, string $userId): bool {
        return ctype_digit($userId)
            && (string) $user->getAuthIdentifier() === $userId;
    },
    [
        'guards' => ['sanctum'],
    ]
);

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});
