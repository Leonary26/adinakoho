<?php

namespace App\Http\Controllers;

use App\Events\CommentPosted;
use App\Events\ReactionUpdated;
use App\Models\Event;
use App\Models\Comment;
use App\Models\CommentReport;
use App\Services\OptionalBroadcast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicInteractionController extends Controller
{
    public function report(Request $request, Event $event, Comment $comment): JsonResponse
    {
        abort_unless($event->is_published && (int) $comment->event_id === (int) $event->id, 404);
        abort_if(DB::table('blocked_visitors')->where('ip_hash', $this->ipHash($request))->exists(), 403, 'Votre acc?s aux interactions a ?t? bloqu? par la mod?ration.');
        $data = $request->validate(['reason' => ['required', 'string', 'in:spam,harassment,inappropriate,other']]);
        $report = CommentReport::firstOrCreate([
            'comment_id' => $comment->id,
            'visitor_hash' => $this->visitorHash($request),
        ], ['reason' => $data['reason']]);
        abort_if(! $report->wasRecentlyCreated, 409, 'Vous avez déjà signalé ce commentaire.');
        return response()->json(['message' => 'Signalement transmis à la modération.'], 201);
    }

    public function comments(Event $event): JsonResponse
    {
        abort_unless($event->is_published, 404);
        $comments = $event->approvedComments()->latest()->limit(50)->get()->reverse()->values()->map(fn ($comment) => [
            'id' => $comment->id, 'nickname' => $comment->nickname, 'body' => $comment->body, 'time' => $comment->created_at->diffForHumans(),
        ]);
        return response()->json(['comments' => $comments]);
    }

    public function comment(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->is_published, 404);
        abort_unless(in_array($event->status, ['live', 'upcoming'], true), 409, 'La discussion est terminée.');
        abort_if(DB::table('blocked_visitors')->where('ip_hash', $this->ipHash($request))->exists(), 403, 'Votre accès aux interactions a été bloqué par la modération.');
        $data = $request->validate([
            'nickname' => ['required', 'string', 'min:2', 'max:40'],
            'body' => ['required', 'string', 'min:1', 'max:1000'],
        ]);

        $comment = $event->comments()->create([
            ...$data,
            'nickname' => trim(strip_tags($data['nickname'])),
            'body' => trim($data['body']),
            'visitor_hash' => $this->visitorHash($request),
            'ip_hash' => $this->ipHash($request),
        ]);
        $payload = ['id' => $comment->id, 'nickname' => $comment->nickname, 'body' => $comment->body, 'time' => $comment->created_at->diffForHumans()];
        app(OptionalBroadcast::class)->send(new CommentPosted($event->id, $payload));

        return response()->json(['comment' => $payload], 201);
    }

    public function reaction(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->is_published, 404);
        abort_if(DB::table('blocked_visitors')->where('ip_hash', $this->ipHash($request))->exists(), 403, 'Votre accès aux interactions a été bloqué par la modération.');
        $data = $request->validate(['type' => ['required', 'string', 'in:like,heart,fire,clap']]);
        $key = ['event_id' => $event->id, 'visitor_hash' => $this->visitorHash($request), 'type' => $data['type']];
        $deleted = DB::table('reactions')->where($key)->delete() > 0;
        if (! $deleted) DB::table('reactions')->insert($key + ['created_at' => now(), 'updated_at' => now()]);
        $count = DB::table('reactions')->where('event_id', $event->id)->where('type', $data['type'])->count();
        app(OptionalBroadcast::class)->send(new ReactionUpdated($event->id, $data['type'], $count));

        return response()->json(['type' => $data['type'], 'count' => $count, 'active' => ! $deleted]);
    }

    public function heartbeat(Request $request, Event $event): JsonResponse
    {
        abort_unless($event->is_published, 404);
        $key = ['event_id' => $event->id, 'visitor_hash' => $this->visitorHash($request)];
        DB::transaction(function () use ($key, $event) {
            $inserted = DB::table('event_view_sessions')->insertOrIgnore($key + ['last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            if ($inserted) $event->increment('views_count');
            DB::table('event_view_sessions')->where($key)->update(['last_seen_at' => now(), 'updated_at' => now()]);
        });
        $online = DB::table('event_view_sessions')->where('event_id', $event->id)->where('last_seen_at', '>=', now()->subMinutes(2))->count();

        return response()->json(['viewers' => $online]);
    }

    private function visitorHash(Request $request): string
    {
        return hash_hmac('sha256', $request->session()->getId().'|'.$request->ip(), (string) config('app.key'));
    }

    private function ipHash(Request $request): string
    {
        return hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
    }
}
