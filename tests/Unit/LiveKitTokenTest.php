<?php

namespace Tests\Unit;

use Agence104\LiveKit\AccessToken;
use App\Services\LiveKit;
use Tests\TestCase;

class LiveKitTokenTest extends TestCase
{
    public function test_livekit_configuration_rejects_a_secret_shorter_than_thirty_two_characters(): void
    {
        config([
            'services.livekit.url' => 'wss://example.livekit.cloud',
            'services.livekit.api_url' => 'https://example.livekit.cloud',
            'services.livekit.api_key' => 'test-api-key',
            'services.livekit.api_secret' => str_repeat('s', 20),
        ]);

        $service = app(LiveKit::class);
        self::assertFalse($service->configured());
        self::assertStringContainsString('32 caractères', $service->configurationMessage());
    }

    public function test_viewer_token_can_subscribe_but_cannot_publish_media_or_data(): void
    {
        config(['services.livekit.api_key' => 'test-api-key', 'services.livekit.api_secret' => str_repeat('s', 48)]);

        $jwt = app(LiveKit::class)->token('event-room', 'viewer-random-id', 'Spectateur', false);
        $grant = (new AccessToken('test-api-key', str_repeat('s', 48)))->fromJwt($jwt)->getVideoGrant();

        self::assertFalse($grant->isCanPublish());
        self::assertFalse($grant->isCanPublishData());
        self::assertTrue($grant->isCanSubscribe());
    }

    public function test_admin_token_can_publish_to_its_event_room(): void
    {
        config(['services.livekit.api_key' => 'test-api-key', 'services.livekit.api_secret' => str_repeat('s', 48)]);

        $jwt = app(LiveKit::class)->token('event-room', 'admin-42', 'ADINAKOHO Admin', true);
        $grant = (new AccessToken('test-api-key', str_repeat('s', 48)))->fromJwt($jwt)->getVideoGrant();

        self::assertTrue($grant->isCanPublish());
        self::assertFalse($grant->isCanPublishData());
        self::assertTrue($grant->isCanSubscribe());
    }
}
