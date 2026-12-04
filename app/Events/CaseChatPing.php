<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class CaseChatPing implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public int $userId
    ) {
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(
                'case-chat.users.' . $this->userId
            ),
        ];
    }

    public function broadcastAs(): string
    {
        return 'case-chat.ping';
    }

    public function broadcastWith(): array
    {
        return [
            'message' => 'Соединение чата работает.',
            'sent_at' => now()->toIso8601String(),
        ];
    }
}