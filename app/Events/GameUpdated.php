<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "Something changed." Carries a version number and nothing else: clients then fetch their own view,
 * which is the only place private information (a hand) is ever sent. Guests are not Laravel users, so
 * the channel is public; the game's unguessable uuid is the only thing naming it and nothing secret rides on it.
 */
class GameUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public string $uuid, public int $version) {}

    public function broadcastOn(): Channel
    {
        return new Channel('game.'.$this->uuid);
    }

    public function broadcastAs(): string
    {
        return 'GameUpdated';
    }

    /** @return array{version: int} */
    public function broadcastWith(): array
    {
        return ['version' => $this->version];
    }
}
