<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CommentModerated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(public int $eventId, public int $commentId) {}

    public function broadcastOn(): array { return [new Channel('events.'.$this->eventId)]; }
    public function broadcastAs(): string { return 'comment.moderated'; }
    public function broadcastWith(): array { return ['id' => $this->commentId]; }
}
