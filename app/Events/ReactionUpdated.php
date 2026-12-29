<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReactionUpdated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(public int $eventId, public string $type, public int $count) {}

    public function broadcastOn(): array { return [new Channel('events.'.$this->eventId)]; }
    public function broadcastAs(): string { return 'reaction.updated'; }
    public function broadcastWith(): array { return ['type' => $this->type, 'count' => $this->count]; }
}
