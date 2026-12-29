<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommentReport extends Model
{
    protected $fillable = ['comment_id', 'visitor_hash', 'reason', 'status', 'reviewed_by'];

    public function comment(): BelongsTo { return $this->belongsTo(Comment::class); }
}
