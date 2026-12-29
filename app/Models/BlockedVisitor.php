<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlockedVisitor extends Model
{
    protected $fillable = ['ip_hash', 'reason', 'blocked_by'];
    protected $hidden = ['ip_hash'];
}
