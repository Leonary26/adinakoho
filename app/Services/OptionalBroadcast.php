<?php

namespace App\Services;

use Throwable;

class OptionalBroadcast
{
    public function send(object $event): void
    {
        try {
            broadcast($event);
        } catch (Throwable $exception) {
            logger()->warning('Real-time broadcast unavailable; HTTP polling remains active.', ['exception' => $exception::class]);
        }
    }
}
