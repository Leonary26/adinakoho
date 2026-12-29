<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Services\YouTubeVideo;

class Event extends Model
{
    protected $fillable = [
        'created_by', 'title', 'slug', 'description', 'category', 'location', 'cover_path',
        'status', 'stream_source', 'livekit_room_name', 'scheduled_at', 'started_at', 'ended_at', 'youtube_live_url', 'youtube_replay_url', 'is_published',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function approvedComments(): HasMany
    {
        return $this->comments()->where('approved', true);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class);
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_published', true)->where(function (Builder $query) {
            $query->whereIn('status', ['upcoming', 'live'])
                ->orWhere(fn (Builder $ended) => $ended->where('status', 'ended')->whereNotNull('youtube_replay_url'));
        });
    }

    public function getYouTubeVideoIdAttribute(): ?string
    {
        return YouTubeVideo::id($this->status === 'ended' ? $this->youtube_replay_url : $this->youtube_live_url);
    }
}
