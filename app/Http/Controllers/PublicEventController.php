<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\LiveKit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicEventController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $filter = $request->query('status');
        $base = Event::public()->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('title', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%')));
        $liveEvents = (clone $base)->where('status', 'live')->where(fn ($query) => $query->where('stream_source', 'livekit')->orWhereNotNull('youtube_live_url'))->latest('started_at')->get();
        $upcomingEvents = (clone $base)->where('status', 'upcoming')->orderByRaw('scheduled_at IS NULL')->orderBy('scheduled_at')->limit(6)->get();
        $replays = (clone $base)->where('status', 'ended')->whereNotNull('youtube_replay_url')->latest('ended_at')->limit(4)->get();
        if ($filter === 'live') $upcomingEvents = collect();
        if ($filter === 'upcoming') $liveEvents = collect();
        if ($filter === 'replays') { $liveEvents = collect(); $upcomingEvents = collect(); }

        return view('public.home', compact('liveEvents', 'upcomingEvents', 'replays', 'search', 'filter'));
    }

    public function show(Event $event): View
    {
        abort_unless($event->is_published, 404);
        return view('public.event', [
            'event' => $event,
            'initialStatus' => $event->status,
            'streamSource' => $event->stream_source ?: 'youtube',
            'livekitTokenUrl' => route('events.livekit.token', $event),
            'youtubeEmbedUrl' => $event->youtube_video_id ? 'https://www.youtube-nocookie.com/embed/'.$event->youtube_video_id.'?enablejsapi=1&playsinline=1&rel=0' : null,
            'comments' => $event->approvedComments()->latest()->limit(50)->get()->reverse()->values(),
            'reactions' => $event->reactions()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
        ]);
    }

    public function status(Event $event, LiveKit $liveKit): JsonResponse
    {
        abort_unless($event->is_published, 404);
        if ($event->stream_source === 'livekit' && $event->status === 'live' && $liveKit->configured()) {
            try {
                if (! $liveKit->publisherPresent($event)) $event->update(['status' => 'ended', 'ended_at' => now()]);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
        return response()->json([
            'status' => $event->status,
            'video_id' => $event->youtube_video_id,
            'stream_source' => $event->stream_source ?: 'youtube',
            'reactions' => $event->reactions()->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
        ]);
    }

    public function replays(): View
    {
        return view('public.replays', ['events' => Event::public()->where('status', 'ended')->whereNotNull('youtube_replay_url')->latest('ended_at')->paginate(12)]);
    }
}
