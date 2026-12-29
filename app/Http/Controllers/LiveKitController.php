<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\LiveKit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class LiveKitController extends Controller
{
    public function studio(Event $event, LiveKit $liveKit): View
    {
        abort_unless($event->stream_source === 'livekit', 404);

        return view('admin.livekit.studio', [
            'event' => $event,
            'configured' => $liveKit->configured(),
            'configurationMessage' => $liveKit->configurationMessage(),
        ]);
    }

    public function publisherToken(Request $request, Event $event, LiveKit $liveKit): JsonResponse
    {
        abort_unless($event->stream_source === 'livekit', 404);
        abort_if(! $liveKit->configured(), 503, $liveKit->configurationMessage());
        abort_if($event->status === 'live', 409, 'Cet événement est déjà en direct.');
        abort_if(Event::where('status', 'live')->whereKeyNot($event->id)->exists(), 409, 'Un autre événement est déjà en direct.');

        $room = $liveKit->roomName($event);

        return response()->json([
            'url' => config('services.livekit.url'),
            'token' => $liveKit->token($room, 'admin-'.$event->id, 'ADINAKOHO Admin', true),
            'room' => $room,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function confirmStarted(Request $request, Event $event, LiveKit $liveKit): JsonResponse
    {
        abort_unless($event->stream_source === 'livekit', 404);
        abort_if(! $liveKit->configured(), 503, $liveKit->configurationMessage());
        abort_if($event->status === 'live', 409, 'Cet événement est déjà en direct.');
        abort_if(Event::where('status', 'live')->whereKeyNot($event->id)->exists(), 409, 'Un autre événement est déjà en direct.');
        $request->validate([
            'audio_published' => ['required', 'accepted'],
            'video_published' => ['required', 'accepted'],
        ]);

        try {
            $participants = $liveKit->rooms()->listParticipants($liveKit->roomName($event));
            $adminPresent = collect($participants->getParticipants())->contains(function ($participant) use ($event): bool {
                if ($participant->getIdentity() !== 'admin-'.$event->id) return false;
                $trackTypes = collect($participant->getTracks())->map(fn ($track) => $track->getType());

                return $trackTypes->contains(\Livekit\TrackType::AUDIO) && $trackTypes->contains(\Livekit\TrackType::VIDEO);
            });
        } catch (Throwable $exception) {
            logger()->warning('LiveKit operation failed.', ['exception' => $exception::class]);
            return response()->json(['message' => 'La connexion de l’administrateur n’a pas pu être confirmée auprès de LiveKit.'], 503);
        }

        abort_unless($adminPresent, 409, 'Le diffuseur n’est pas connecté à la salle LiveKit.');
        $event->update(['status' => 'live', 'started_at' => now(), 'ended_at' => null, 'youtube_replay_url' => null]);

        return response()->json(['status' => 'live']);
    }

    public function stop(Event $event, LiveKit $liveKit): JsonResponse
    {
        abort_unless($event->stream_source === 'livekit', 404);
        abort_if(! $liveKit->configured(), 503, $liveKit->configurationMessage());

        try {
            $liveKit->rooms()->deleteRoom($liveKit->roomName($event));
        } catch (Throwable $exception) {
            logger()->warning('LiveKit operation failed.', ['exception' => $exception::class]);
            return response()->json(['message' => 'LiveKit n’a pas pu arrêter la salle. Réessayez.'], 503);
        }

        $event->update(['status' => 'ended', 'ended_at' => now()]);

        return response()->json(['status' => 'ended']);
    }

    public function viewerToken(Event $event, LiveKit $liveKit): JsonResponse
    {
        abort_unless($event->is_published, 404);
        abort_unless($event->stream_source === 'livekit' && $event->status === 'live' && $event->livekit_room_name, 409, 'Le direct n’a pas commencé.');
        abort_if(! $liveKit->configured(), 503, 'Le lecteur LiveKit est temporairement indisponible.');

        try {
            if (! $liveKit->publisherPresent($event)) {
                $event->update(['status' => 'ended', 'ended_at' => now()]);
                abort(409, 'Le diffuseur a quitté le direct.');
            }
        } catch (Throwable $exception) {
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpException) throw $exception;
            logger()->warning('LiveKit operation failed.', ['exception' => $exception::class]);
            return response()->json(['message' => 'LiveKit ne peut pas confirmer la présence du diffuseur.'], 503);
        }

        return response()->json([
            'url' => config('services.livekit.url'),
            'token' => $liveKit->token($event->livekit_room_name, 'viewer-'.Str::random(24), 'Spectateur', false),
        ])->header('Cache-Control', 'no-store, private');
    }
}
