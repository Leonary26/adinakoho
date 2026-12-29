<?php

namespace App\Services;

use Agence104\LiveKit\AccessToken;
use Agence104\LiveKit\AccessTokenOptions;
use Agence104\LiveKit\RoomServiceClient;
use Agence104\LiveKit\VideoGrant;
use App\Models\Event;
use Livekit\TrackType;
use Illuminate\Support\Str;
use RuntimeException;

class LiveKit
{
    public function configured(): bool
    {
        $secret = (string) config('services.livekit.api_secret');

        return filled(config('services.livekit.url'))
            && filled(config('services.livekit.api_url'))
            && filled(config('services.livekit.api_key'))
            && strlen($secret) >= 32;
    }

    public function configurationMessage(): string
    {
        $secret = (string) config('services.livekit.api_secret');
        if (filled(config('services.livekit.url')) && filled(config('services.livekit.api_url')) && filled(config('services.livekit.api_key')) && $secret !== '' && strlen($secret) < 32) {
            return 'LIVEKIT_API_SECRET semble incomplet. Le secret doit faire au moins 32 caractères; recopiez-le depuis LiveKit Cloud dans .env sans le partager.';
        }

        return 'LiveKit n’est pas configuré. Renseignez LIVEKIT_URL, LIVEKIT_API_URL, LIVEKIT_API_KEY et LIVEKIT_API_SECRET dans .env.';
    }

    public function roomName(Event $event): string
    {
        if (! $event->livekit_room_name) {
            $event->forceFill(['livekit_room_name' => 'adinakoho-event-'.$event->getKey().'-'.Str::lower(Str::random(10))])->save();
        }

        return $event->livekit_room_name;
    }

    public function token(string $room, string $identity, string $name, bool $canPublish): string
    {
        $grant = (new VideoGrant())
            ->setRoomJoin()
            ->setRoomName($room)
            ->setCanPublish($canPublish)
            ->setCanPublishData(false)
            ->setCanSubscribe(true);
        if (! $canPublish) {
            $grant->setCanPublishSources([]);
        }

        $options = (new AccessTokenOptions())
            ->setIdentity($identity)
            ->setName($name)
            ->setTtl($canPublish ? 900 : 3600);

        return (new AccessToken(config('services.livekit.api_key'), config('services.livekit.api_secret')))
            ->init($options)
            ->setGrant($grant)
            ->toJwt();
    }

    public function rooms(): RoomServiceClient
    {
        if (! $this->configured()) {
            throw new RuntimeException($this->configurationMessage());
        }

        return new RoomServiceClient(
            config('services.livekit.api_url'),
            config('services.livekit.api_key'),
            config('services.livekit.api_secret'),
        );
    }

    public function publisherPresent(Event $event): bool
    {
        if (! $event->livekit_room_name) return false;

        $participants = $this->rooms()->listParticipants($event->livekit_room_name);

        return collect($participants->getParticipants())->contains(function ($participant) use ($event): bool {
            if ($participant->getIdentity() !== 'admin-'.$event->id) return false;
            $types = collect($participant->getTracks())->map(fn ($track) => $track->getType());

            return $types->contains(TrackType::AUDIO) && $types->contains(TrackType::VIDEO);
        });
    }
}
