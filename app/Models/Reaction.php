<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reaction extends Model
{
    protected $fillable = ['event_id', 'visitor_hash', 'type'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
