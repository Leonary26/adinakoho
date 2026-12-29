<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model
{
    protected $fillable = ['event_id', 'nickname', 'body', 'visitor_hash', 'ip_hash', 'approved', 'moderated_by'];

    protected function casts(): array
    {
        return ['approved' => 'boolean'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
