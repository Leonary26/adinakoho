<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $liveEvents = Event::where('status', 'live')->where(fn ($query) => $query->where('stream_source', 'livekit')->orWhereNotNull('youtube_live_url'))->get();
        $onlineViewers = $liveEvents->isEmpty() ? 0 : DB::table('event_view_sessions')
            ->whereIn('event_id', $liveEvents->pluck('id'))
            ->where('last_seen_at', '>=', now()->subMinutes(2))
            ->count();

        return view('admin.dashboard', [
            'events' => Event::latest('updated_at')->limit(8)->get(),
            'totalEvents' => Event::count(),
            'totalViews' => Event::sum('views_count'),
            'reactionCount' => DB::table('reactions')->count(),
            'liveCount' => $liveEvents->count(),
            'viewerCount' => $onlineViewers,
            'commentCount' => Comment::count(),
            'replayCount' => Event::whereNotNull('youtube_replay_url')->count(),
            'participantCount' => DB::table('event_view_sessions')->distinct()->count('visitor_hash'),
        ]);
    }
}
