<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

final class CaseChatChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        private int $userId,
        private array $payload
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
        return 'case-chat.changed';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}